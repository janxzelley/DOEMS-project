<?php
$pageTitle = $pageTitle ?? 'Voter';
$voterName = $voterName ?? ($_SESSION['voter_name'] ?? 'Voter');
$topbarVoterId = (int)($_SESSION['voter_id'] ?? 0);

if (!isset($voterPhoto)) {
    $voterPhoto = null;
    if ($topbarVoterId > 0) {
        $tbStmt = $pdo->prepare("SELECT photo FROM voters WHERE id = :id");
        $tbStmt->execute(['id' => $topbarVoterId]);
        $voterPhoto = $tbStmt->fetchColumn() ?: null;
    }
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

$doemsVoterNotifs = [];
$vnRows = $pdo->query(
    "SELECT id, title, status, start_date, end_date, created_at FROM elections
     WHERE status IN ('upcoming','ongoing','completed')"
)->fetchAll();
foreach ($vnRows as $e) {
    $eid = (int)$e['id'];
    if ($e['status'] === 'ongoing') {
        $doemsVoterNotifs[] = [
            'icon' => 'ballot.svg',
            'html' => '<b>' . htmlspecialchars($e['title']) . '</b> is now open for voting',
            'time' => $e['start_date'],
            'url'  => 'vote.php?election_id=' . $eid,
        ];
    } elseif ($e['status'] === 'upcoming') {
        $doemsVoterNotifs[] = [
            'icon' => 'election-day.svg',
            'html' => 'New election: <b>' . htmlspecialchars($e['title']) . '</b> has been scheduled',
            'time' => $e['created_at'] ?: $e['start_date'],
            'url'  => 'vote.php?election_id=' . $eid,
        ];
    } else {
        $doemsVoterNotifs[] = [
            'icon' => 'results-step.svg',
            'html' => 'Results for <b>' . htmlspecialchars($e['title']) . '</b> are now available',
            'time' => $e['end_date'],
            'url'  => 'results.php?election_id=' . $eid,
        ];
    }
}
usort($doemsVoterNotifs, fn($a, $b) => strtotime($b['time']) <=> strtotime($a['time']));
$doemsVoterNotifs = array_slice($doemsVoterNotifs, 0, 5);

$doemsVoterNotifReadAt = null;
if ($topbarVoterId > 0) {
    $vrStmt = $pdo->prepare("SELECT notif_read_at FROM voters WHERE id = :id");
    $vrStmt->execute(['id' => $topbarVoterId]);
    $doemsVoterNotifReadAt = $vrStmt->fetchColumn() ?: null;
}
$doemsVoterLatestNotifAt = $doemsVoterNotifs[0]['time'] ?? null;
$doemsVoterHasUnreadNotif = $doemsVoterLatestNotifAt !== null
    && (!$doemsVoterNotifReadAt || strtotime($doemsVoterLatestNotifAt) > strtotime($doemsVoterNotifReadAt));
?>
<header class="dash-topbar">
    <button class="hamburger-btn" id="sidebarToggleBtn" type="button" aria-label="Open menu">
        <span></span><span></span><span></span>
    </button>
    <h1><?= htmlspecialchars($pageTitle) ?></h1>
    <div class="top-spacer"></div>
    <div class="bell-wrap" id="bellBtn">
        <img src="../assets/icons/bell.svg">
        <?php if ($doemsVoterHasUnreadNotif): ?><span class="bell-dot"></span><?php endif; ?>
        <div class="notif-dropdown">
            <span class="ud-role">Notifications</span>
            <?php if (empty($doemsVoterNotifs)): ?>
                <div class="notif-empty">No new notifications</div>
            <?php else: ?>
                <?php foreach ($doemsVoterNotifs as $n): ?>
                    <a class="notif-item" href="<?= htmlspecialchars($n['url']) ?>">
                        <div class="notif-icon"><img src="../assets/icons/<?= $n['icon'] ?>"></div>
                        <div>
                            <p><?= $n['html'] ?></p>
                            <span class="notif-time"><?= doems_time_ago($n['time']) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
                <a class="notif-viewall" href="notifications.php">View all notifications</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="top-user" id="userMenuBtn">
        <div class="avatar<?= !empty($voterPhoto) ? ' has-photo' : '' ?>">
            <?php if (!empty($voterPhoto)): ?>
                <img src="../assets/uploads/voters/<?= htmlspecialchars($voterPhoto) ?>" alt="">
            <?php else: ?>
                <img src="../assets/icons/user-circle.svg">
            <?php endif; ?>
        </div>
        <div class="who">
            <b><?= htmlspecialchars($voterName) ?></b>
            <span class="caret">&#9662;</span>
        </div>
        <div class="user-dropdown">
            <span class="ud-role">Signed in as Voter</span>
            <a href="settings.php"><img src="../assets/icons/user-circle.svg">Settings</a>
            <a href="../logout.php" id="logoutBtn2" class="danger"><img src="../assets/icons/logout.svg">Logout</a>
        </div>
    </div>
</header>
