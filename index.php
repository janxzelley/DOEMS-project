<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

$loggedInAs = null;
if (!empty($_SESSION['admin_id'])) {
    $loggedInAs = [
        'label' => 'Admin',
        'name' => $_SESSION['admin_name'] ?? 'Admin'
    ];
} elseif (!empty($_SESSION['voter_id'])) {
    $loggedInAs = [
        'label' => 'Voter',
        'name' => $_SESSION['voter_name'] ?? 'Voter'
    ];
}

$featuredElection = $pdo->query(
    "SELECT * FROM elections WHERE status IN ('ongoing','upcoming','completed')
     ORDER BY FIELD(status,'ongoing','upcoming','completed'), start_date DESC LIMIT 1"
)->fetch();

$landingCandidatesByPosition = [];
if ($featuredElection) {
    $stmt = $pdo->prepare(
        "SELECT c.*, p.title AS position_title FROM candidates c
         JOIN positions p ON p.id = c.position_id
         WHERE c.election_id = :eid
         ORDER BY p.display_order ASC, c.display_order ASC"
    );
    $stmt->execute(['eid' => $featuredElection['id']]);
    foreach ($stmt->fetchAll() as $c) {
        $landingCandidatesByPosition[$c['position_id']]['title'] = $c['position_title'];
        $landingCandidatesByPosition[$c['position_id']]['candidates'][] = $c;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>DOEMS</title>
    <link rel="stylesheet" href="assets/css/style.css?v=13">
</head>
<body>

<header class="landing-header" id="landingHeader">
    <div class="nav-pill">
        <a class="nav-brand" href="#home" aria-label="DOEMS home">
            <img src="assets/icons/logo-doems.svg" alt="DOEMS">
        </a>

        <nav class="nav" id="landingNav">
            <a href="#home">Home</a>
            <a href="#about">About</a>
            <a href="#positions">Positions</a>
            <a href="#candidates">Candidates</a>
            <a href="#contacts">Contacts</a>
            <?php if ($loggedInAs): ?>
                <a href="dashboard.php">Dashboard</a>
                <span class="signed-in-as">Signed in as <b><?= htmlspecialchars($loggedInAs['name']) ?></b> (<?= htmlspecialchars($loggedInAs['label']) ?>)</span>
            <?php endif; ?>
            <?php  ?>
            <?php if ($loggedInAs): ?>
                <a class="nav-auth" href="logout.php" id="logoutBtn2">Logout</a>
            <?php else: ?>
                <a class="nav-auth" href="login.php">Login</a>
            <?php endif; ?>
        </nav>

        <div class="header-actions">
            <?php if ($loggedInAs): ?>
                <a class="login-top" href="logout.php" id="logoutBtn">Logout</a>
            <?php else: ?>
                <a class="login-top" href="login.php">Login</a>
            <?php endif; ?>
            <button class="nav-toggle-btn" id="navToggleBtn" type="button" aria-label="Toggle navigation menu" aria-expanded="false">
                <span></span><span></span><span></span>
            </button>
        </div>
    </div>
</header>
<div class="nav-backdrop" id="navBackdrop"></div>

<main>

<section class="hero" id="home">
   
    <h1><span>Your Vote.</span> <span>Your Voice.</span> <span>Our Future.</span></h1>
    <div class="hero-ctas">
        <a class="cta" href="login.php">View Ongoing Election</a>
        <a class="cta-outline" href="#about">Learn More</a>
    </div>

    <div class="hero-visual">
        <img class="hero-photo" src="assets/img/campus-hero.jpg" alt="">
        <div class="hero-shade"></div>
        <span class="float-chip chip-a"><i></i>One ballot per student</span>
        <img class="hero-art" src="assets/icons/vote-box.png" alt="Ballot box">
        <span class="float-chip chip-b"><i></i>Results the moment voting closes</span>
    </div>
</section>

<section class="manifesto reveal">
    <svg class="manifesto-globe" fill="none" stroke="currentColor" stroke-width="0.5" viewBox="0 0 100 100" aria-hidden="true">
        <circle cx="50" cy="50" r="48"></circle>
        <ellipse cx="50" cy="50" rx="24" ry="48"></ellipse>
        <ellipse cx="50" cy="50" rx="48" ry="24"></ellipse>
        <line x1="2" x2="98" y1="50" y2="50"></line>
        <line x1="50" x2="50" y1="2" y2="98"></line>
    </svg>
    <h2>One secure platform for every department officer election. Log in, cast your ballot, and see results the moment voting closes.</h2>
</section>

<section class="section-wrap" id="about">
    <div class="section-inner">
        <div class="split">
            <div class="split-panel reveal">
                <div class="mock-card">
                    <div class="mock-head">
                        <b><img src="assets/icons/logo.png" alt="">Your Ballot</b>
                        <span class="mock-dots"><i></i><i></i><i></i></span>
                    </div>
                    <div class="mock-rows">
                        <div class="mock-row on"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg></span><span class="t">President</span><small>Selected</small></div>
                        <div class="mock-row on"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg></span><span class="t">Vice President</span><small>Selected</small></div>
                        <div class="mock-row on"><span class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg></span><span class="t">Secretary</span><small>Selected</small></div>
                        <div class="mock-row"><span class="ico"></span><span class="t">Treasurer</span><small>Abstain</small></div>
                    </div>
                </div>
            </div>
            <div class="split-copy reveal">
                <h2>About DOEMS</h2>
                <p>The Department Officer Election Management System (DOEMS) gives students a fast, transparent, and secure way to elect their department officers online — no paper ballots, no manual tallying, no guesswork. Every step of the process, from registration to results, is designed to be simple and trustworthy.</p>
                <div class="about-points">
                    <div class="about-point">
                        <h4>Verified Voter Access</h4>
                        <p>Only registered students with a verified Student ID can log in and cast a vote.</p>
                    </div>
                    <div class="about-point">
                        <h4>One Vote, One Voice</h4>
                        <p>Every voter gets exactly one ballot per election to keep results fair and accurate.</p>
                    </div>
                    <div class="about-point">
                        <h4>Instant, Transparent Results</h4>
                        <p>Once voting closes, results are tallied automatically and published for everyone to see.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-wrap" id="positions">
    <div class="section-inner" style="padding-bottom:40px">
        <div class="section-head reveal" style="margin-bottom:0">
            <h2>Positions Open for Election</h2>
            <p>These are the department officer seats students will vote for each election cycle.</p>
        </div>
    </div>
    <div class="positions-marquee">
        <div class="positions-track">
            <?php
            $doems_positions = [
                ['President', 'Leads the department council and represents students in university-wide matters.'],
                ['Vice President', 'Supports the President, oversees committees, and steps in as acting head when needed.'],
                ['Secretary', 'Keeps official records, minutes, and communications for the department council.'],
                ['Treasurer', 'Manages department funds, dues, and financial reports with full accountability.'],
                ['Auditor', 'Reviews council spending and activities to make sure everything checks out.'],
                ['Communications', 'Handles announcements and communication between the council and the student body.'],
                ['Procurement Officer', 'Handles announcements and communication between the council and the student body.'],
                ['Peace and Order Officer', 'Handles announcements and communication between the council and the student body.'],
            ];

            for ($doems_rep = 0; $doems_rep < 2; $doems_rep++):
                foreach ($doems_positions as $doems_pos):
            ?>
            <div class="position-card" <?= $doems_rep === 1 ? 'aria-hidden="true"' : '' ?>>
                <h4><?= $doems_pos[0] ?></h4>
                <p><?= $doems_pos[1] ?></p>
            </div>
            <?php
                endforeach;
            endfor;
            ?>
        </div>
    </div>
</section>

<section class="section-wrap" id="candidates">
    <div class="section-inner">
        <div class="section-head reveal">
            <h2>Candidates</h2>
            <p>Meet the students running for department office this election.</p>
        </div>

        <?php if (!$landingCandidatesByPosition): ?>
        <div class="candidates-panel reveal">
            <h3>Candidate list coming soon</h3>
            <p>Official candidates will be published here once the department opens nominations and the election period begins. Check back closer to voting day.</p>
        </div>
        <?php else: ?>
        <div class="landing-candidates reveal">
            <?php if ($featuredElection['status'] !== 'ongoing'): ?>
                <p class="landing-candidates-note">
                    Running for <b><?= htmlspecialchars($featuredElection['title']) ?></b>
                    (<?= htmlspecialchars(ucfirst($featuredElection['status'])) ?>)
                </p>
            <?php endif; ?>
            <?php foreach ($landingCandidatesByPosition as $group): ?>
                <h4 class="candidate-group-title"><?= htmlspecialchars($group['title']) ?></h4>
                <div class="candidate-grid">
                    <?php foreach ($group['candidates'] as $c): ?>
                        <div class="candidate-card">
                            <div class="candidate-photo">
                                <?php if (!empty($c['photo']) && is_file(__DIR__ . '/assets/uploads/candidates/' . basename($c['photo']))): ?>
                                    <img src="assets/uploads/candidates/<?= htmlspecialchars($c['photo']) ?>" alt="" onerror="this.onerror=null;this.src='assets/icons/user-circle.svg';this.className='candidate-placeholder';">
                                <?php else: ?>
                                    <img src="assets/icons/user-circle.svg" class="candidate-placeholder">
                                <?php endif; ?>
                            </div>
                            <p class="candidate-name"><?= htmlspecialchars($c['name']) ?></p>
                            <?php if (!empty($c['partylist'])): ?>
                                <span class="pill blue"><?= htmlspecialchars($c['partylist']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($c['platform'])): ?>
                                <p class="candidate-platform"><?= htmlspecialchars($c['platform']) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<section class="section-wrap" id="contacts">
    <div class="section-inner">
        <div class="section-head reveal">
            <h2>Contacts</h2>
            <p>Questions about the election or need help with your account? Reach out.</p>
        </div>
        <div class="contacts-grid">
            <div class="contact-card reveal" data-reveal-group="contacts">
                <h4>Election Committee</h4>
                <p>doems.ictscommittee.edu.ph<br>For election rules, disputes, and general inquiries.</p>
            </div>
            <div class="contact-card reveal" data-reveal-group="contacts">
                <h4>Information and Communication Technology Society</h4>
                <p>ICT 7, 2nd Floor, FCIS Building</p>
            </div>
            <div class="contact-card reveal" data-reveal-group="contacts">
                <h4>Office Hours</h4>
                <p>Monday – Friday<br>8:00 AM – 5:00 PM (closed on holidays)</p>
            </div>
        </div>
    </div>
</section>

<section class="cta-section reveal">
    <h2>Ready to make your voice count?</h2>
    <?php if ($loggedInAs): ?>
        <a class="cta" href="dashboard.php">Go to your dashboard</a>
    <?php else: ?>
        <a class="cta" href="login.php">Log in to vote</a>
    <?php endif; ?>
</section>

</main>

<footer class="site-footer">
    <div class="footer-inner">
        <div class="footer-grid">
            <div>
                <h4>Explore</h4>
                <a href="#home">Home</a>
                <a href="#about">About</a>
                <a href="#positions">Positions</a>
                <a href="#candidates">Candidates</a>
            </div>
            <div>
                <h4>Account</h4>
                <?php if ($loggedInAs): ?>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="logout.php">Logout</a>
                <?php else: ?>
                    <a href="login.php">Login</a>
                    <a href="forgot-password.php">Forgot password</a>
                <?php endif; ?>
            </div>
            <div>
                <h4>Contacts</h4>
                <p>Election Committee<br>doems.ictscommittee.edu.ph</p>
                <p>ICT 7, 2nd Floor, FCIS Building</p>
            </div>
            <div>
                <h4>Office Hours</h4>
                <p>Monday – Friday<br>8:00 AM – 5:00 PM<br>(closed on holidays)</p>
            </div>
        </div>

        <div class="footer-bottom">
            <span>© <?= date('Y') ?> DOEMS. All rights reserved.</span>
            <span>Information and Communication Technology Society</span>
        </div>
    </div>
</footer>

<script src="assets/js/site-popup.js?v=2"></script>

<?php if (isset($_GET['welcome']) && $loggedInAs): ?>
<script>
    SitePopup.toast({
        type: 'success',
        title: 'Welcome, <?= addslashes($loggedInAs['name']) ?>!'
    });
</script>
<?php endif; ?>

<?php if ($loggedInAs): ?>
<?php include __DIR__ . '/assets/inc/logout-modal.php'; ?>
<?php endif; ?>

<script>
    
    (function () {
        var header = document.getElementById('landingHeader');
        if (!header) return;
        var onScroll = function () {
            header.classList.toggle('is-scrolled', window.scrollY > 24);
        };
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
    })();

    (function () {
        var toggleBtn = document.getElementById('navToggleBtn');
        var nav = document.getElementById('landingNav');
        var backdrop = document.getElementById('navBackdrop');
        if (!toggleBtn || !nav || !backdrop) return;

        function closeNav() {
            nav.classList.remove('open');
            backdrop.classList.remove('open');
            toggleBtn.classList.remove('open');
            toggleBtn.setAttribute('aria-expanded', 'false');
        }

        toggleBtn.addEventListener('click', function () {
            var willOpen = !nav.classList.contains('open');
            nav.classList.toggle('open', willOpen);
            backdrop.classList.toggle('open', willOpen);
            toggleBtn.classList.toggle('open', willOpen);
            toggleBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
        backdrop.addEventListener('click', closeNav);
        nav.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', closeNav);
        });
    })();

    
    (function () {
        var items = document.querySelectorAll('.reveal');
        if (!items.length) return;

        if (!('IntersectionObserver' in window)) {
            items.forEach(function (el) { el.classList.add('in'); });
            return;
        }

        var groupCounts = {};
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                var el = entry.target;
                var group = el.getAttribute('data-reveal-group');
                var delay = 0;
                if (group) {
                    groupCounts[group] = (groupCounts[group] || 0);
                    delay = groupCounts[group] * 90;
                    groupCounts[group]++;
                }
                setTimeout(function () { el.classList.add('in'); }, delay);
                observer.unobserve(el);
            });
        }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });

        items.forEach(function (el) { observer.observe(el); });
    })();

</script>

</body>
</html>