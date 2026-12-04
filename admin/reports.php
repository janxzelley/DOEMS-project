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

$export = (string)($_GET['export'] ?? '');
if ($export !== '') {
    $filename = 'doems_' . $export . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');

    if ($export === 'roster') {
        fputcsv($out, ['Name', 'Student ID', 'Imported At']);
        $rows = $pdo->query("SELECT name, student_id, imported_at FROM eligible_students ORDER BY name ASC")->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, [$r['name'], $r['student_id'], $r['imported_at']]);
        }
    } elseif ($export === 'voters') {
        fputcsv($out, ['Name', 'Student ID', 'Course', 'Year Level', 'Registered At']);
        $rows = $pdo->query("SELECT name, student_id, course, year_level, created_at FROM voters ORDER BY name ASC")->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, [$r['name'], $r['student_id'], $r['course'], $r['year_level'], $r['created_at']]);
        }
    } elseif ($export === 'results' && $electionId > 0) {
        fputcsv($out, ['Position', 'Candidate', 'Partylist', 'Votes']);
        $stmt = $pdo->prepare(
            "SELECT p.title AS position_title, c.name, c.partylist,
                (SELECT COUNT(*) FROM votes v WHERE v.candidate_id = c.id) AS vote_count
             FROM candidates c
             JOIN positions p ON p.id = c.position_id
             WHERE c.election_id = :eid
             ORDER BY p.display_order ASC, vote_count DESC"
        );
        $stmt->execute(['eid' => $electionId]);
        foreach ($stmt->fetchAll() as $r) {
            fputcsv($out, [$r['position_title'], $r['name'], $r['partylist'], $r['vote_count']]);
        }
    } elseif ($export === 'turnout' && $electionId > 0) {
        fputcsv($out, ['Voter Name', 'Student ID', 'Has Voted']);
        $stmt = $pdo->prepare(
            "SELECT v.name, v.student_id,
                EXISTS(SELECT 1 FROM votes vt WHERE vt.voter_id = v.id AND vt.election_id = :eid) AS has_voted
             FROM voters v ORDER BY v.name ASC"
        );
        $stmt->execute(['eid' => $electionId]);
        foreach ($stmt->fetchAll() as $r) {
            fputcsv($out, [$r['name'], $r['student_id'], $r['has_voted'] ? 'Yes' : 'No']);
        }
    }

    fclose($out);
    exit;
}

$totalRoster = (int)$pdo->query("SELECT COUNT(*) FROM eligible_students")->fetchColumn();
$totalVoters = (int)$pdo->query("SELECT COUNT(*) FROM voters")->fetchColumn();

$tab = ($_GET['tab'] ?? '') === 'election' ? 'election' : 'exports';
$activeNav = 'reports-' . $tab;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Reports</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=13">
</head>
<body>

<div class="dash">

    <?php include __DIR__ . '/inc/sidebar.php'; ?>

    <div class="dash-main">
        <?php $pageTitle = 'Reports'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if ($tab === 'exports'): ?>

            <div class="panel-grid">
                <div class="panel">
                    <h3>Student List</h3>
                    <p class="panel-sub"><?= $totalRoster ?> pre-approved students on file.</p>
                    <a class="primary" href="?export=roster" style="text-decoration:none">
                        <span class="btn-label">Download Student List CSV</span>
                    </a>
                </div>
                <div class="panel">
                    <h3>Registered Voters</h3>
                    <p class="panel-sub"><?= $totalVoters ?> voter accounts registered.</p>
                    <a class="primary" href="?export=voters" style="text-decoration:none">
                        <span class="btn-label">Download Voters CSV</span>
                    </a>
                </div>
            </div>

            <?php else: ?>

            <div class="panel">
                <h3>Per-Election Reports</h3>
                <p class="panel-sub">Choose an election to export its results and voter turnout.</p>

                <?php if (!$elections): ?>
                    <div class="empty-state">
                        <img src="../assets/icons/secure-step.svg">
                        <p>No elections yet. Create one first.</p>
                    </div>
                <?php else: ?>
                    <form method="get" action="" class="election-switch" style="margin-bottom:16px">
                        <input type="hidden" name="tab" value="election">
                        <select name="election_id" onchange="this.form.submit()">
                            <?php foreach ($elections as $e): ?>
                                <option value="<?= (int)$e['id'] ?>" <?= (int)$e['id'] === $electionId ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($e['title']) ?> (<?= htmlspecialchars(ucfirst($e['status'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <div class="report-btn-row">
                        <a class="secondary" href="?tab=election&export=results&election_id=<?= (int)$electionId ?>" style="text-decoration:none">
                            <img src="../assets/icons/results-step.svg">Download Results CSV
                        </a>
                        <a class="secondary" href="?tab=election&export=turnout&election_id=<?= (int)$electionId ?>" style="text-decoration:none;margin-left:12px">
                            <img src="../assets/icons/group.svg">Download Turnout CSV
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <?php endif; ?>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>

</body>
</html>
