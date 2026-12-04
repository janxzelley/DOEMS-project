<?php
$activeNav = $activeNav ?? '';

$perElectionSections = ['positions', 'candidates', 'voting', 'results'];
$section = null;
foreach (array_merge(['settings', 'students', 'elections', 'reports', 'users'], $perElectionSections) as $s) {
    if (strpos($activeNav, $s . '-') === 0) { $section = $s; break; }
}

$sideElectionsBySection = [];
foreach ($perElectionSections as $s) {
    $countCol = $s === 'positions'
        ? "(SELECT COUNT(*) FROM positions WHERE election_id = e.id)"
        : ($s === 'candidates' ? "(SELECT COUNT(*) FROM candidates WHERE election_id = e.id)" : "0");
    $sideElectionsBySection[$s] = $pdo->query(
        "SELECT e.id, e.title, $countCol AS item_count FROM elections e ORDER BY e.start_date DESC"
    )->fetchAll();
}

$sectionLabels = [
    'settings' => 'Settings', 'students' => 'Register Students', 'elections' => 'Elections',
    'positions' => 'Positions', 'candidates' => 'Candidates', 'voting' => 'Voting',
    'results' => 'Results', 'reports' => 'Reports', 'users' => 'Users',
];
$sectionIcons = [
    'positions' => 'shield.svg', 'candidates' => 'user-small.svg',
    'voting' => 'ballot.svg', 'results' => 'results-step.svg',
];

function doems_side_group(string $icon, string $label, array $children, string $activeNav): void {
    $isActive = false;
    foreach ($children as $c) { if ($c['key'] === $activeNav) { $isActive = true; break; } }
    ?>
    <div class="side-group<?= $isActive ? ' open has-active' : '' ?>">
        <button type="button" class="side-group-btn">
            <img class="nav-icon" src="../assets/icons/<?= $icon ?>">
            <span><?= htmlspecialchars($label) ?></span>
            <img class="side-group-chevron" src="../assets/icons/chevron-down.svg">
        </button>
        <div class="side-subnav">
            <div class="side-subnav-inner">
                <?php foreach ($children as $c): ?>
                <a class="<?= $c['key'] === $activeNav ? 'active' : '' ?>" href="<?= htmlspecialchars($c['href']) ?>"><?= htmlspecialchars($c['label']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php
}
?>
<aside class="dash-sidebar">
    <div class="side-logo">
        <img src="../assets/icons/logo-doems.svg">
    </div>
    <span class="side-role">Administrator</span>

    <nav class="side-nav">
        <a class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">
            <img src="../assets/icons/dashboard.svg">Dashboard
        </a>

        <?php doems_side_group('group.svg', 'Register Students', [
            ['href' => 'students.php?tab=upload', 'label' => 'Upload List', 'key' => 'students-upload'],
            ['href' => 'students.php?tab=add', 'label' => 'Add One Student', 'key' => 'students-add'],
            ['href' => 'students.php?tab=roster', 'label' => 'Student List', 'key' => 'students-roster'],
        ], $activeNav); ?>

        <?php doems_side_group('election-day.svg', 'Elections', [
            ['href' => 'elections.php?tab=add', 'label' => 'Add Election', 'key' => 'elections-add'],
            ['href' => 'elections.php?tab=list', 'label' => 'Elections', 'key' => 'elections-list'],
        ], $activeNav); ?>

        <?php foreach ($perElectionSections as $s):
            $children = [];
            if (in_array($s, ['positions', 'candidates'], true)) {
                $children[] = ['href' => $s . '.php?tab=add', 'label' => 'Add ' . ($s === 'positions' ? 'Position' : 'Candidate'), 'key' => $s . '-add'];
            }
            if (!$sideElectionsBySection[$s]) {
                $children[] = ['href' => 'elections.php?tab=add', 'label' => 'No elections yet — add one', 'key' => '__none__'];
            }
            foreach ($sideElectionsBySection[$s] as $e) {
                $countSuffix = in_array($s, ['positions', 'candidates'], true) ? ' (' . (int)$e['item_count'] . ')' : '';
                $children[] = [
                    'href' => $s . '.php?election_id=' . (int)$e['id'],
                    'label' => $e['title'] . $countSuffix,
                    'key' => $s . '-election-' . $e['id'],
                ];
            }
        ?>
        <?php doems_side_group($sectionIcons[$s], $sectionLabels[$s], $children, $activeNav); ?>
        <?php endforeach; ?>

        <?php doems_side_group('ballot.svg', 'Reports', [
            ['href' => 'reports.php?tab=exports', 'label' => 'Student & Voter Exports', 'key' => 'reports-exports'],
            ['href' => 'reports.php?tab=election', 'label' => 'Per-Election Reports', 'key' => 'reports-election'],
        ], $activeNav); ?>

        <?php doems_side_group('shield-blue.svg', 'Users', [
            ['href' => 'users.php?tab=add', 'label' => 'Add User', 'key' => 'users-add'],
            ['href' => 'users.php?tab=list', 'label' => 'Users', 'key' => 'users-list'],
        ], $activeNav); ?>
    </nav>
</aside>
