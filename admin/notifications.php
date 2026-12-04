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
$activeNav = 'notifications';

if ($myId > 0) {
    $pdo->prepare("UPDATE admins SET notif_read_at = NOW() WHERE id = :id")->execute(['id' => $myId]);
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

$allNotifications = $pdo->query(
    "SELECT name, student_id, course, year_level, created_at
     FROM voters ORDER BY created_at DESC LIMIT 100"
)->fetchAll();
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
                <p class="panel-sub">New voter registrations, most recent first.</p>

                <?php if (empty($allNotifications)): ?>
                    <div class="empty-state">
                        <img src="../assets/icons/bell.svg">
                        <p>No notifications yet.</p>
                    </div>
                <?php else: ?>
                    <div class="notif-list-page">
                        <?php foreach ($allNotifications as $v): ?>
                            <div class="notif-item">
                                <div class="notif-icon"><img src="../assets/icons/user-small.svg"></div>
                                <div>
                                    <p><b><?= htmlspecialchars($v['name']) ?></b> registered as a voter</p>
                                    <span class="notif-time"><?= doems_time_ago($v['created_at']) ?></span>
                                </div>
                            </div>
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
