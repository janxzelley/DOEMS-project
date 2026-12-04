<?php
$pageTitle = $pageTitle ?? 'Admin';
$adminName = $adminName ?? ($_SESSION['admin_name'] ?? 'Admin');

$topbarAdminId = (int)($_SESSION['admin_id'] ?? 0);
if (!isset($adminPhoto)) {
    $adminPhoto = null;
    if ($topbarAdminId > 0) {
        $tbStmt = $pdo->prepare("SELECT photo FROM admins WHERE id = :id");
        $tbStmt->execute(['id' => $topbarAdminId]);
        $adminPhoto = $tbStmt->fetchColumn() ?: null;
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

$doemsRecentVoters = $pdo->query(
    "SELECT name, student_id, course, year_level, created_at
     FROM voters ORDER BY created_at DESC LIMIT 5"
)->fetchAll();

$doemsNotifReadAt = null;
if ($topbarAdminId > 0) {
    $nrStmt = $pdo->prepare("SELECT notif_read_at FROM admins WHERE id = :id");
    $nrStmt->execute(['id' => $topbarAdminId]);
    $doemsNotifReadAt = $nrStmt->fetchColumn() ?: null;
}
$doemsLatestNotifAt = $doemsRecentVoters[0]['created_at'] ?? null;
$doemsHasUnreadNotif = $doemsLatestNotifAt !== null
    && (!$doemsNotifReadAt || strtotime($doemsLatestNotifAt) > strtotime($doemsNotifReadAt));
?>
<header class="dash-topbar">
    <button class="hamburger-btn" id="sidebarToggleBtn" type="button" aria-label="Open menu">
        <span></span><span></span><span></span>
    </button>
    <h1><?= htmlspecialchars($pageTitle) ?></h1>
    <div class="top-spacer"></div>
    <div class="bell-wrap" id="bellBtn">
        <img src="../assets/icons/bell.svg">
        <?php if ($doemsHasUnreadNotif): ?><span class="bell-dot"></span><?php endif; ?>
        <div class="notif-dropdown">
            <span class="ud-role">Notifications</span>
            <?php if (empty($doemsRecentVoters)): ?>
                <div class="notif-empty">No new notifications</div>
            <?php else: ?>
                <?php foreach ($doemsRecentVoters as $v): ?>
                    <div class="notif-item">
                        <div class="notif-icon"><img src="../assets/icons/user-small.svg"></div>
                        <div>
                            <p><b><?= htmlspecialchars($v['name']) ?></b> registered as a voter</p>
                            <span class="notif-time"><?= doems_time_ago($v['created_at']) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <a class="notif-viewall" href="notifications.php">View all notifications</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="top-user" id="userMenuBtn">
        <div class="avatar<?= !empty($adminPhoto) ? ' has-photo' : '' ?>">
            <?php if (!empty($adminPhoto)): ?>
                <img src="../assets/uploads/admins/<?= htmlspecialchars($adminPhoto) ?>" alt="">
            <?php else: ?>
                <img src="../assets/icons/user-circle.svg">
            <?php endif; ?>
        </div>
        <div class="who">
            <b><?= htmlspecialchars($adminName) ?></b>
            <span class="caret">&#9662;</span>
        </div>
        <div class="user-dropdown">
            <span class="ud-role">Signed in as Admin</span>
            <a href="settings.php"><img src="../assets/icons/user-circle.svg">Settings</a>
            <a href="../logout.php" id="logoutBtn2" class="danger"><img src="../assets/icons/logout.svg">Logout</a>
        </div>
    </div>
</header>