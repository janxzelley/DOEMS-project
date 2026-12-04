<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_admin();

$myId = (int)($_SESSION['admin_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM admins WHERE id = :id");
$stmt->execute(['id' => $myId]);
$me = $stmt->fetch();
$adminName = $me['name'] ?? ($_SESSION['admin_name'] ?? 'Admin');
$adminPhoto = $me['photo'] ?? null;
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

$totalVoters     = (int)$pdo->query("SELECT COUNT(*) FROM voters")->fetchColumn();
$totalElections  = (int)$pdo->query("SELECT COUNT(*) FROM elections")->fetchColumn();
$totalCandidates = (int)$pdo->query("SELECT COUNT(*) FROM candidates")->fetchColumn();
$totalVotesCast  = (int)$pdo->query("SELECT COUNT(*) FROM votes")->fetchColumn();

$ongoingElection = $pdo->query(
    "SELECT * FROM elections WHERE status = 'ongoing' ORDER BY start_date DESC LIMIT 1"
)->fetch();

$ongoingTurnoutPct = 0;
$ongoingVotedCount = 0;
if ($ongoingElection) {
    $votedStmt = $pdo->prepare("SELECT COUNT(DISTINCT voter_id) FROM votes WHERE election_id = :eid");
    $votedStmt->execute(['eid' => $ongoingElection['id']]);
    $ongoingVotedCount = (int)$votedStmt->fetchColumn();
    $ongoingTurnoutPct = $totalVoters > 0 ? round(($ongoingVotedCount / $totalVoters) * 100) : 0;
}

$upcomingElections = $pdo->query(
    "SELECT * FROM elections WHERE status IN ('ongoing','upcoming')
     ORDER BY FIELD(status,'ongoing','upcoming'), start_date ASC LIMIT 5"
)->fetchAll();

$recentVoters = $pdo->query(
    "SELECT name, student_id, course, year_level, created_at
     FROM voters ORDER BY created_at DESC LIMIT 5"
)->fetchAll();

if (!function_exists('doems_time_ago')) {
    function doems_time_ago(?string $datetime): string {
        if (!$datetime || ($ts = strtotime($datetime)) === false) return '';
        $diff = time() - $ts;
        if ($diff < 60) return 'just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';
        if ($diff < 86400) return floor($diff / 3600) . 'h ago';
        if ($diff < 604800) return floor($diff / 86400) . 'd ago';
        return date('M j', strtotime($datetime));
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=13">
</head>
<body>

<div class="dash">

    <?php include __DIR__ . '/inc/sidebar.php'; ?>

    <div class="dash-main">
        <?php $pageTitle = 'Admin Dashboard'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <div class="welcome-banner">
                <div>
                    <h2>Welcome back, <?= htmlspecialchars(explode(' ', trim($adminName))[0] ?: $adminName) ?>!</h2>
                    
                </div>
                <?php if ($ongoingElection): ?>
                    <span class="badge">&#9679; Voting is live &mdash; <?= htmlspecialchars($ongoingElection['title']) ?></span>
                <?php else: ?>
                    <span class="badge">No election is open for voting right now</span>
                <?php endif; ?>
            </div>

            <div class="stat-grid">
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon"><img src="../assets/icons/group.svg"></div>
                        <span class="stat-tag">Total</span>
                    </div>
                    <p class="stat-num"><?= $totalVoters ?></p>
                    <p class="stat-label">Registered Voters</p>
                </div>
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon"><img src="../assets/icons/election-day.svg"></div>
                        <span class="stat-tag">Total</span>
                    </div>
                    <p class="stat-num"><?= $totalElections ?></p>
                    <p class="stat-label">Elections</p>
                </div>
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon"><img src="../assets/icons/user-small.svg"></div>
                        <span class="stat-tag">Total</span>
                    </div>
                    <p class="stat-num"><?= $totalCandidates ?></p>
                    <p class="stat-label">Candidates</p>
                </div>
                <div class="stat-card">
                    <div class="stat-top">
                        <div class="stat-icon"><img src="../assets/icons/ballot.svg"></div>
                        <span class="stat-tag">All time</span>
                    </div>
                    <p class="stat-num"><?= $totalVotesCast ?></p>
                    <p class="stat-label">Votes Cast</p>
                </div>
            </div>

            <div class="panel-grid">

                <div class="panel">
                    <div class="panel-head">
                        <h3><?= $ongoingElection ? 'Live Turnout' : 'Elections at a Glance' ?></h3>
                        <a class="view-all" href="<?= $ongoingElection ? 'voting.php' : 'elections.php' ?>">View all</a>
                    </div>

                    <?php if ($ongoingElection): ?>
                        <p class="panel-sub"><?= htmlspecialchars($ongoingElection['title']) ?> is currently open for voting.</p>
                        <div class="turnout-big"><?= $ongoingTurnoutPct ?>%</div>
                        <div class="turnout-bar-track">
                            <div class="turnout-bar-fill" style="width:<?= $ongoingTurnoutPct ?>%"></div>
                        </div>
                        <p class="turnout-sub"><b><?= $ongoingVotedCount ?></b> of <b><?= $totalVoters ?></b> registered voters have voted</p>
                    <?php elseif ($upcomingElections): ?>
                        <p class="panel-sub">Elections that are open or coming up soon.</p>
                        <div class="ue-list">
                            <?php foreach ($upcomingElections as $e): ?>
                                <a class="ue-item" href="positions.php?election_id=<?= (int)$e['id'] ?>" style="text-decoration:none;color:inherit">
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
                            <p>No elections yet.</p>
                            <p><a href="elections.php" class="secondary-link">Create your first election &rarr;</a></p>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <div class="panel-head">
                        <h3>Recently Registered Voters</h3>
                        <a class="view-all" href="students.php">View all</a>
                    </div>
                    <?php if ($recentVoters): ?>
                        <div class="table-scroll"><table class="mini-table">
                            <thead><tr><th>Name</th><th>ID Number</th><th>Registered</th></tr></thead>
                            <tbody>
                            <?php foreach ($recentVoters as $v): ?>
                                <tr>
                                    <td><?= htmlspecialchars($v['name']) ?></td>
                                    <td><?= htmlspecialchars($v['student_id']) ?></td>
                                    <td><?= doems_time_ago($v['created_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                        <div class="empty-state">
                            <img src="../assets/icons/group.svg">
                            <p>No voters registered yet.</p>
                            <p><a href="students.php" class="secondary-link">Register your first students &rarr;</a></p>
                        </div>
                    <?php endif; ?>
                </div>

            </div>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>

</body>
</html>
