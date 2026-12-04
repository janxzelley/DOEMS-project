<?php
$activeNav = $activeNav ?? '';

$voteElections = $pdo->query(
    "SELECT id, title, status FROM elections WHERE status IN ('ongoing','upcoming','completed') ORDER BY FIELD(status,'ongoing','upcoming','completed'), start_date DESC"
)->fetchAll();
$resultsElections = $pdo->query(
    "SELECT id, title, status FROM elections WHERE status = 'completed' ORDER BY start_date DESC"
)->fetchAll();

function doems_voter_side_group(string $icon, string $label, array $children, string $activeNav, string $emptyText): void {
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
                <?php if (!$children): ?>
                    <span class="secondary-link" style="padding:8px 14px;font-size:13px;display:block"><?= htmlspecialchars($emptyText) ?></span>
                <?php endif; ?>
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
    <span class="side-role">Voter</span>

    <nav class="side-nav">
        <a class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">
            <img src="../assets/icons/dashboard.svg">Dashboard
        </a>
        <a class="<?= $activeNav === 'candidates' ? 'active' : '' ?>" href="candidates.php">
            <img src="../assets/icons/group.svg">Candidates
        </a>

        <?php
        $voteChildren = array_map(fn($e) => ['href' => 'vote.php?election_id=' . (int)$e['id'], 'label' => $e['title'], 'key' => 'vote-election-' . $e['id']], $voteElections);
        doems_voter_side_group('ballot.svg', 'Vote', $voteChildren, $activeNav, 'No elections yet.');

        $resultsChildren = array_map(fn($e) => ['href' => 'results.php?election_id=' . (int)$e['id'], 'label' => $e['title'], 'key' => 'results-election-' . $e['id']], $resultsElections);
        doems_voter_side_group('results-step.svg', 'Results', $resultsChildren, $activeNav, 'No results available yet.');
        ?>
    </nav>
</aside>
