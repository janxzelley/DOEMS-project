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

$activeNav = 'dashboard';

function doems_election_status_pill(string $status): string {
    $map = [
        'draft'     => 'gray',
        'upcoming'  => 'blue',
        'ongoing'   => 'green',
        'completed' => 'gray',
    ];
    return $map[$status] ?? 'gray';
}

$elections = $pdo->query(
    "SELECT * FROM elections WHERE status IN ('ongoing','upcoming','completed')
     ORDER BY FIELD(status,'ongoing','upcoming','completed'), start_date DESC"
)->fetchAll();

$ongoingElection = null;
foreach ($elections as $e) {
    if ($e['status'] === 'ongoing') { $ongoingElection = $e; break; }
}

$hasVotedOngoing = false;
if ($ongoingElection) {
    $vStmt = $pdo->prepare("SELECT COUNT(*) FROM votes WHERE voter_id = :vid AND election_id = :eid");
    $vStmt->execute(['vid' => $myId, 'eid' => $ongoingElection['id']]);
    $hasVotedOngoing = (int)$vStmt->fetchColumn() > 0;
}

$myVotesCastStmt = $pdo->prepare("SELECT COUNT(DISTINCT election_id) FROM votes WHERE voter_id = :vid");
$myVotesCastStmt->execute(['vid' => $myId]);
$myElectionsVotedIn = (int)$myVotesCastStmt->fetchColumn();

$electionsAvailable = count(array_filter($elections, fn($e) => $e['status'] !== 'draft'));
$electionsOpenNow = count(array_filter($elections, fn($e) => $e['status'] === 'ongoing'));

$upcomingList = array_values(array_filter($elections, fn($e) => in_array($e['status'], ['ongoing', 'upcoming'], true)));
$upcomingList = array_slice($upcomingList, 0, 5);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Voter Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=13">
</head>
<body>

<div class="dash">

    <?php include __DIR__ . '/inc/sidebar.php'; ?>

    <div class="dash-main">
        <?php $pageTitle = 'Dashboard'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <div class="welcome-banner">
                <div>
                    <h2>Welcome, <?= htmlspecialchars(explode(' ', trim($voterName))[0] ?: $voterName) ?>! </h2>
                    <p>Here's what's happening with elections you can take part in.</p>
                </div>
                <?php if ($ongoingElection && !$hasVotedOngoing): ?>
                    <span class="badge">&#9679; <?= htmlspecialchars($ongoingElection['title']) ?> is open &mdash; cast your vote!</span>
                <?php elseif ($ongoingElection && $hasVotedOngoing): ?>
                    <span class="badge">&#9989; You've voted in <?= htmlspecialchars($ongoingElection['title']) ?></span>
                <?php else: ?>
                    <span class="badge">No election is open for voting right now</span>
                <?php endif; ?>
            </div>

            <div class="stat-grid">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon"><img src="../assets/icons/election-day.svg"></div>
                        <span class="stat-tag">Available</span>
                    </div>
                    <p class="stat-num"><?= $electionsAvailable ?></p>
                    <p class="stat-label">Elections You Can See</p>
                </div>
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon"><img src="../assets/icons/vote-step.svg"></div>
                        <span class="stat-tag">Now</span>
                    </div>
                    <p class="stat-num"><?= $electionsOpenNow ?></p>
                    <p class="stat-label">Open For Voting</p>
                </div>
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon"><img src="../assets/icons/ballot.svg"></div>
                        <span class="stat-tag">You</span>
                    </div>
                    <p class="stat-num"><?= $myElectionsVotedIn ?></p>
                    <p class="stat-label">Ballots You've Submitted</p>
                </div>
            </div>

            <?php if ($ongoingElection && !$hasVotedOngoing): ?>
            <div class="qa-grid" style="grid-template-columns: 1fr">
                <a class="qa-card qa-green" href="vote.php?election_id=<?= (int)$ongoingElection['id'] ?>">
                    <div class="qa-icon"><img src="../assets/icons/vote-step.svg"></div>
                    <p class="qa-label">Cast Your Vote &mdash; <?= htmlspecialchars($ongoingElection['title']) ?> &rarr;</p>
                </a>
            </div>
            <?php endif; ?>

            <div class="panel-grid">

                <div class="panel">
                    <div class="panel-head">
                        <h3>Elections</h3>
                        <a class="view-all" href="vote.php">View all</a>
                    </div>

                    <?php if ($upcomingList): ?>
                        <p class="panel-sub">Elections that are open or coming up soon.</p>
                        <div class="ue-list">
                            <?php foreach ($upcomingList as $e): ?>
                                <a class="ue-item" href="vote.php?election_id=<?= (int)$e['id'] ?>" style="text-decoration:none;color:inherit">
                                    <div class="ue-date">
                                        <span class="ue-mon"><?= htmlspecialchars(date('M', strtotime($e['start_date']))) ?></span>
                                        <span class="ue-day"><?= htmlspecialchars(date('j', strtotime($e['start_date']))) ?></span>
                                    </div>
                                    <div class="ue-info">
                                        <p class="ue-title"><?= htmlspecialchars($e['title']) ?></p>
                                        <p class="ue-range">
                                            <?= htmlspecialchars(date('M j, Y g:i A', strtotime($e['start_date']))) ?>
                                            &rarr;
                                            <?= htmlspecialchars(date('M j, Y g:i A', strtotime($e['end_date']))) ?>
                                        </p>
                                    </div>
                                    <span class="pill <?= doems_election_status_pill($e['status']) ?>"><?= htmlspecialchars(ucfirst($e['status'])) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <img src="../assets/icons/election-day.svg">
                            <p>No elections are open or upcoming right now.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h3>Your Profile</h3>
                    <p class="panel-sub">A quick look at the information on file for you.</p>
                    <div class="profile-row"><span>ID Number</span><span><?= htmlspecialchars($me['student_id']) ?></span></div>
                    <div class="profile-row"><span>Course</span><span><?= htmlspecialchars((string)($me['course'] ?: '—')) ?></span></div>
                    <div class="profile-row"><span>Year Level</span><span><?= htmlspecialchars((string)($me['year_level'] ?: '—')) ?></span></div>
                    <div class="profile-row"><span>Email</span><span><?= htmlspecialchars((string)($me['email'] ?: 'Not set')) ?></span></div>
                    <p class="panel-sub" style="margin:16px 0 0"><a href="settings.php" class="secondary-link">Update your profile &rarr;</a></p>
                </div>

            </div>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>

</body>
</html>
