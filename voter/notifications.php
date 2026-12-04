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
$activeNav = 'notifications';

if ($myId > 0) {
    $pdo->prepare("UPDATE voters SET notif_read_at = NOW() WHERE id = :id")->execute(['id' => $myId]);
}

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

$allNotifications = [];
$vnRows = $pdo->query(
    "SELECT id, title, status, start_date, end_date, created_at FROM elections
     WHERE status IN ('upcoming','ongoing','completed')"
)->fetchAll();
foreach ($vnRows as $e) {
    $eid = (int)$e['id'];
    if ($e['status'] === 'ongoing') {
        $allNotifications[] = [
            'icon' => 'ballot.svg',
            'html' => '<b>' . htmlspecialchars($e['title']) . '</b> is now open for voting',
            'time' => $e['start_date'],
            'url'  => 'vote.php?election_id=' . $eid,
        ];
    } elseif ($e['status'] === 'upcoming') {
        $allNotifications[] = [
            'icon' => 'election-day.svg',
            'html' => 'New election: <b>' . htmlspecialchars($e['title']) . '</b> has been scheduled',
            'time' => $e['created_at'] ?: $e['start_date'],
            'url'  => 'vote.php?election_id=' . $eid,
        ];
    } else {
        $allNotifications[] = [
            'icon' => 'results-step.svg',
            'html' => 'Results for <b>' . htmlspecialchars($e['title']) . '</b> are now available',
            'time' => $e['end_date'],
            'url'  => 'results.php?election_id=' . $eid,
        ];
    }
}
usort($allNotifications, fn($a, $b) => strtotime($b['time']) <=> strtotime($a['time']));
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Notifications</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=13">
</head>
<body>

<div class="dash">

    <?php include __DIR__ . '/inc/sidebar.php'; ?>

    <div class="dash-main">
        <?php $pageTitle = 'Notifications'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <div class="panel">
                <div class="panel-head">
                    <h3>All Notifications</h3>
                    <a class="home-btn" href="dashboard.php">
                        <img src="../assets/icons/dashboard.svg">Home
                    </a>
                </div>
                <p class="panel-sub">Election updates, most recent first.</p>

                <?php if (empty($allNotifications)): ?>
                    <div class="empty-state">
                        <img src="../assets/icons/bell.svg">
                        <p>No notifications yet.</p>
                    </div>
                <?php else: ?>
                    <div class="notif-list-page">
                        <?php foreach ($allNotifications as $n): ?>
                            <a class="notif-item" href="<?= htmlspecialchars($n['url']) ?>">
                                <div class="notif-icon"><img src="../assets/icons/<?= $n['icon'] ?>"></div>
                                <div>
                                    <p><?= $n['html'] ?></p>
                                    <span class="notif-time"><?= doems_time_ago($n['time']) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>

</body>
</html>