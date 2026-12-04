<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../lib/event_emitter.php';
require_once __DIR__ . '/../lib/ballot_handlers.php';
require_voter();

$myId = (int)($_SESSION['voter_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM voters WHERE id = :id");
$stmt->execute(['id' => $myId]);
$me = $stmt->fetch();
$voterName = $me['name'] ?? ($_SESSION['voter_name'] ?? 'Voter');
$voterPhoto = $me['photo'] ?? null;
$notice = null;

$elections = $pdo->query(
    "SELECT * FROM elections WHERE status IN ('ongoing','upcoming','completed')
     ORDER BY FIELD(status,'ongoing','upcoming','completed'), start_date DESC"
)->fetchAll();

$electionId = (int)($_POST['election_id'] ?? $_GET['election_id'] ?? 0);
if ($electionId <= 0 && $elections) {
    $electionId = (int)$elections[0]['id'];
}

$currentElection = null;
foreach ($elections as $e) {
    if ((int)$e['id'] === $electionId) { $currentElection = $e; break; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cast_vote') {
    if (!$currentElection || $currentElection['status'] !== 'ongoing') {
        $notice = ['type' => 'error', 'text' => 'Voting is not open for this election.'];
    } else {
        $alreadyVotedStmt = $pdo->prepare("SELECT COUNT(*) FROM votes WHERE voter_id = :vid AND election_id = :eid");
        $alreadyVotedStmt->execute(['vid' => $myId, 'eid' => $electionId]);
        if ((int)$alreadyVotedStmt->fetchColumn() > 0) {
            $notice = ['type' => 'error', 'text' => 'You have already voted in this election.'];
        } else {
            $posStmt = $pdo->prepare("SELECT id FROM positions WHERE election_id = :eid");
            $posStmt->execute(['eid' => $electionId]);
            $positionIds = array_map(fn($r) => (int)$r['id'], $posStmt->fetchAll());

            $toInsert = [];
            foreach ($positionIds as $pid) {
                $candidateId = (int)($_POST['position_' . $pid] ?? 0);
                if ($candidateId <= 0) continue;

                $check = $pdo->prepare(
                    "SELECT id FROM candidates WHERE id = :cid AND position_id = :pid AND election_id = :eid"
                );
                $check->execute(['cid' => $candidateId, 'pid' => $pid, 'eid' => $electionId]);
                if ($check->fetch()) {
                    $toInsert[] = ['position_id' => $pid, 'candidate_id' => $candidateId];
                }
            }

            if (!$toInsert) {
                $notice = ['type' => 'error', 'text' => 'Please select at least one candidate before submitting your ballot.'];
            } else {
                try {
                    $pdo->beginTransaction();
                    $ins = $pdo->prepare(
                        "INSERT INTO votes (election_id, voter_id, position_id, candidate_id)
                         VALUES (:eid, :vid, :pid, :cid)"
                    );
                    foreach ($toInsert as $row) {
                        $ins->execute([
                            'eid' => $electionId,
                            'vid' => $myId,
                            'pid' => $row['position_id'],
                            'cid' => $row['candidate_id'],
                        ]);
                    }
                    $pdo->commit();

                    $eventData = [
                        'voter_id'       => $myId,
                        'voter_name'     => $voterName,
                        'election_id'    => $electionId,
                        'election_title' => $currentElection['title'],
                        'vote_count'     => count($toInsert),
                        'timestamp'      => date('Y-m-d H:i:s'),
                    ];
                    $ballotEvents = new EventEmitter();
                    $ballotEvents->on('ballot.cast', 'handleBallotAuditLog');
                    $ballotEvents->on('ballot.cast', 'handleBallotTallyUpdate');
                    $ballotEvents->on('ballot.cast', 'handleBallotConfirmation');
                    $ballotEvents->on('ballot.cast', function (array $data) {
                        $_SESSION['last_ballot_event'] = $data;
                        error_log('[DOEMS] Lambda handler fired for ballot.cast (voter #' . $data['voter_id'] . ')');
                        return 'Lambda: New ballot detected!';
                    });

                    $handlerLog = $ballotEvents->emit('ballot.cast', $eventData);

                    header("Location: vote.php?election_id=" . $electionId . "&voted=1");
                    exit;
                } catch (Exception $ex) {
                    $pdo->rollBack();
                    $notice = ['type' => 'error', 'text' => 'Something went wrong submitting your ballot. Please try again.'];
                }
            }
        }
    }
}

$hasVoted = false;
$myReceipt = [];
if ($currentElection) {
    $vStmt = $pdo->prepare(
        "SELECT v.position_id, p.title AS position_title, c.id AS candidate_id, c.name AS candidate_name,
                c.partylist, c.photo
         FROM votes v
         JOIN positions p ON p.id = v.position_id
         JOIN candidates c ON c.id = v.candidate_id
         WHERE v.voter_id = :vid AND v.election_id = :eid
         ORDER BY p.display_order ASC"
    );
    $vStmt->execute(['vid' => $myId, 'eid' => $electionId]);
    $myReceipt = $vStmt->fetchAll();
    $hasVoted = count($myReceipt) > 0;
}

$ballotPositions = [];
if ($currentElection && $currentElection['status'] === 'ongoing' && !$hasVoted) {
    $posStmt = $pdo->prepare("SELECT * FROM positions WHERE election_id = :eid ORDER BY display_order ASC");
    $posStmt->execute(['eid' => $electionId]);
    $positionRows = $posStmt->fetchAll();

    foreach ($positionRows as $pos) {
        $candStmt = $pdo->prepare("SELECT * FROM candidates WHERE position_id = :pid ORDER BY display_order ASC");
        $candStmt->execute(['pid' => $pos['id']]);
        $ballotPositions[] = ['position' => $pos, 'candidates' => $candStmt->fetchAll()];
    }
}

$activeNav = 'vote-election-' . $electionId;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS - Vote</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=13">
</head>
<body>

    <?php if ($notice): ?>
        <script>
        (function () {
          var n = <?= json_encode([
              'type'  => $notice['type'],
              'title' => $notice['type'] === 'success' ? 'Success' : ($notice['type'] === 'warning' ? 'Please check' : 'Something went wrong'),
              'text'  => $notice['text'],
          ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
          function show() { if (window.SitePopup) SitePopup.toast(n); }
          if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', show); else show();
        })();
        </script>
    <?php endif; ?>

<div class="dash">

    <?php include __DIR__ . '/inc/sidebar.php'; ?>

    <div class="dash-main">
        <?php $pageTitle = 'Vote'; include __DIR__ . '/inc/topbar.php'; ?>

        <div class="dash-content">

            <?php if (!$elections): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/vote-step.svg">
                    <p>There are no elections available to you yet. Check back soon.</p>
                </div>
            <?php else: ?>

            <?php if ($currentElection['status'] === 'upcoming'): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/election-day.svg">
                    <p><b><?= htmlspecialchars($currentElection['title']) ?></b> hasn't opened for voting yet.</p>
                    <p>Voting opens <?= htmlspecialchars(date('M j, Y g:i A', strtotime($currentElection['start_date']))) ?>.</p>
                </div>

            <?php elseif ($currentElection['status'] === 'completed'): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/secure-step.svg">
                    <p>Voting has closed for <b><?= htmlspecialchars($currentElection['title']) ?></b>.</p>
                    <?php if ($hasVoted): ?>
                        <p>Thanks for casting your ballot &mdash; see how it turned out on the <a href="results.php?election_id=<?= (int)$electionId ?>" class="secondary-link">Results page</a>.</p>
                    <?php else: ?>
                        <p><a href="results.php?election_id=<?= (int)$electionId ?>" class="secondary-link">View the final results &rarr;</a></p>
                    <?php endif; ?>
                </div>

            <?php elseif ($hasVoted): ?>
                <div class="panel">
                    <div class="panel-head">
                        <h3>You've Voted!</h3>
                        <span class="pill green">Ballot submitted</span>
                    </div>
                    <p class="panel-sub">Thanks for participating in <b><?= htmlspecialchars($currentElection['title']) ?></b>. Here's a copy of what you submitted.</p>
                    <div>
                        <?php foreach ($myReceipt as $r): ?>
                            <div class="vote-receipt-row">
                                <div class="vote-receipt-photo">
                                    <?php if (!empty($r['photo'])): ?>
                                        <img src="../assets/uploads/candidates/<?= htmlspecialchars($r['photo']) ?>" alt="">
                                    <?php else: ?>
                                        <img src="../assets/icons/user-circle.svg" class="candidate-placeholder">
                                    <?php endif; ?>
                                </div>
                                <div class="vote-receipt-info">
                                    <p class="vr-position"><?= htmlspecialchars($r['position_title']) ?></p>
                                    <p class="vr-name">
                                        <?= htmlspecialchars($r['candidate_name']) ?>
                                        <?php if (!empty($r['partylist'])): ?><span class="pill blue"><?= htmlspecialchars($r['partylist']) ?></span><?php endif; ?>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="panel-sub" style="margin:18px 0 0">
                        Voting is still open &mdash; results will be available here once this election ends.
                    </p>
                </div>

            <?php elseif (!$ballotPositions): ?>
                <div class="empty-state" style="padding:60px 20px">
                    <img src="../assets/icons/shield.svg">
                    <p>Voting is open, but no positions have been set up for this election yet.</p>
                </div>

            <?php else: ?>
                <form method="post" action="" id="ballotForm" class="confirm-action-form"
                      data-title="Submit your ballot?" data-icon="question"
                      data-text="Once submitted, your ballot cannot be changed. Please review your choices before continuing."
                      data-confirm="Yes, submit my ballot">
                    <input type="hidden" name="action" value="cast_vote">
                    <input type="hidden" name="election_id" value="<?= (int)$electionId ?>">

                    <div class="panel">
                        <div class="panel-head">
                            <h3><?= htmlspecialchars($currentElection['title']) ?></h3>
                            <span class="pill green">Voting Open</span>
                        </div>
                        <p class="panel-sub">Select one candidate per position. You may leave a position blank to abstain from voting for it. You can only submit your ballot once.</p>
                    </div>

                    <?php foreach ($ballotPositions as $bp): $pos = $bp['position']; $cands = $bp['candidates']; ?>
                        <div class="panel ballot-position" style="margin-top:18px">
                            <div class="ballot-position-head">
                                <h4><?= htmlspecialchars($pos['title']) ?></h4>
                                <span><?= (int)$pos['max_winners'] ?> seat<?= (int)$pos['max_winners'] === 1 ? '' : 's' ?></span>
                            </div>

                            <?php if (!$cands): ?>
                                <div class="empty-state">
                                    <img src="../assets/icons/user-circle.svg">
                                    <p>No candidates ran for this position.</p>
                                </div>
                            <?php else: ?>
                                <div class="candidate-grid">
                                    <?php foreach ($cands as $c): ?>
                                        <label class="candidate-vote-card">
                                            <input type="radio" name="position_<?= (int)$pos['id'] ?>" value="<?= (int)$c['id'] ?>">
                                            <span class="vote-check"></span>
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
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="ballot-submit-row">
                        <button class="primary" type="submit">
                            <span class="btn-label">Submit Ballot</span>
                            <span class="dots-container">
                                <span class="dot"></span>
                                <span class="dot"></span>
                                <span class="dot"></span>
                            </span>
                        </button>
                    </div>
                </form>
            <?php endif; ?>

            <?php endif; ?>

        </div>
    </div>
</div>

<?php include __DIR__ . '/inc/scripts.php'; ?>
<script>
    document.querySelectorAll('.candidate-vote-card input[type="radio"]').forEach(function (input) {
        input.addEventListener('change', function () {
            var name = this.name;
            document.querySelectorAll('input[name="' + name + '"]').forEach(function (sibling) {
                sibling.closest('.candidate-vote-card').classList.toggle('is-selected', sibling.checked);
            });
        });
    });
</script>

<?php if (isset($_GET['voted'])):
    $ballotEventPayload = $_SESSION['last_ballot_event'] ?? null;
    $ballotConfirmationText = $_SESSION['ballot_confirmation'] ?? null;
    unset($_SESSION['last_ballot_event'], $_SESSION['ballot_confirmation']);
?>
<script>
    SitePopup.toast({
        type: 'success',
        title: 'Ballot submitted successfully.'<?php if ($ballotConfirmationText): ?>,
        text: <?= json_encode($ballotConfirmationText) ?><?php endif; ?>

    });
</script>
<?php if ($ballotEventPayload): ?>
<script>
(function () {
    var ballotData = <?= json_encode($ballotEventPayload) ?>;

    function handleBallotConfirmationDisplay(e) {
        console.log('Handler 1: Confirmation displayed', e.detail);
    }
    function handleBallotTallyRefresh(e) {
        console.log('Handler 2: Vote tally refreshed for election #' + e.detail.election_id, e.detail);
    }
    function handleBallotClientAudit(e) {
        console.log('Handler 3: Client-side audit entry recorded', e.detail);
    }

    document.addEventListener('ballot:cast', handleBallotConfirmationDisplay);
    document.addEventListener('ballot:cast', handleBallotTallyRefresh);
    document.addEventListener('ballot:cast', handleBallotClientAudit);

    document.addEventListener('ballot:cast', (e) => {
        console.log('Lambda: New ballot detected!', e.detail);
    });

    console.log('Event: Student submitted ballot', ballotData);

    document.dispatchEvent(new CustomEvent('ballot:cast', { detail: ballotData }));
})();
</script>
<?php endif; ?>
<?php endif; ?>

</body>
</html>
