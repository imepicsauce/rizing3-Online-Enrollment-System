<?php
// Keep accepting sign-in submissions from older clients and bookmarked forms.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/portal.php';
    exit;
}
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/enrollment_calendar.php';
require_once __DIR__ . '/config/connection.php';
$school = require __DIR__ . '/config/school.php';
$programs = null;
$windows = [];
try {
    $catalog = enrollment_connection();
    $programs = $catalog->query('SELECT course_code, course_title FROM courses_tbl WHERE is_offered=1 ORDER BY course_title')->fetch_all(MYSQLI_ASSOC);
    $windows = term_windows($catalog);
} catch (mysqli_sql_exception $e) {
    // The public entrance remains usable while the catalog is unavailable.
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Rizing University · Enrollment</title>
<link rel="icon" type="image/png" href="assets/img/crest-orange.png">
<link rel="stylesheet" href="<?= asset_v('assets/css/public.css') ?>">
<link rel="stylesheet" href="<?= asset_v('assets/css/motion.css') ?>">
</head>
<body class="home">
<a class="skip" href="#main">Skip to content</a>
<header class="mast">
    <div class="wrap">
        <a class="brand" href="./"><img class="mark" src="assets/img/crest-white.png" width="48" height="48" alt=""><span>Rizing University</span></a>
        <nav aria-label="Main navigation">
            <a href="#programs">Academics</a>
            <a href="#university">The University</a>
            <a href="#enrollment">Enrollment Guide</a>
            <a class="portal-link" href="portal.php">Portal Sign In</a>
        </nav>
    </div>
</header>
<main id="main">
    <section class="campus-hero" aria-labelledby="welcome-title">
        <div class="hero-image"><img src="assets/img/university-campus.webp" alt="" width="1180" height="773" fetchpriority="high"></div>
        <div class="wrap hero-panel">
            <p class="hero-year">Academic year <?= h(SCHOOL_YEAR) ?></p>
            <h1 id="welcome-title"><span class="hero-intro">Enrollment at</span>Rizing <span class="hero-name">University</span></h1>
            <div class="hero-enrollment">
                <p>Apply to Rizing, get your student ID once the registrar accepts you, then create your account and choose your subjects.</p>
                <div class="actions">
                    <a class="button arrow" href="apply.php">Apply for Enrollment</a>
                    <a class="hero-link" href="status.php">Check Application Status</a>
                </div>
            </div>
        </div>
    </section>
    <section class="programs wrap" id="programs" aria-labelledby="program-heading">
        <div><h2 id="program-heading">Academic programs</h2>
        <p>Once enrolled in a program, use the student portal to view its curriculum and available subjects.</p></div>
        <?php if ($programs) { ?>
        <ul class="program-list">
        <?php foreach ($programs as $program) { ?>
            <li><span><?= h(strtoupper($program['course_code'])) ?></span><strong><?= h($program['course_title']) ?></strong></li>
        <?php } ?>
        </ul>
        <?php } else { ?><p><?= $programs === null ? 'The program catalog is temporarily unavailable.' : 'The registrar has not listed any programs yet.' ?></p><?php } ?>
    </section>
    <section class="guide" id="enrollment" aria-labelledby="guide-heading">
        <div class="wrap">
        <div class="guide-title">
            <h2 id="guide-heading">Enrollment Guide</h2>
            <p>Academic year <strong><?php echo h(SCHOOL_YEAR); ?></strong></p>
        </div>
        <?php if ($windows) { ?>
        <div class="public-calendar" role="region" aria-label="Enrollment dates">
            <?php foreach (SEMESTERS as $semester) {
                if (!isset($windows[$semester])) { continue; }
                $window = $windows[$semester];
                $phase = enrollment_phase($window);
                $nextDate = ['Upcoming'=>'starts', 'Registration'=>'adjustment', 'Adjustment'=>'ends'][$phase] ?? null; ?>
                <div class="calendar-term<?= in_array($phase, ['Registration','Adjustment'], true) ? ' is-open' : '' ?>"><header><strong><?= h($semester) ?></strong><span><?= h($phase) ?></span></header>
                <dl><?php foreach (['starts'=>'Registration opens','adjustment'=>'Adjustment begins','ends'=>'Enrollment closes'] as $field=>$label) { ?>
                    <div<?= $field === $nextDate ? ' class="next-date"' : '' ?>><dt><?= $label ?></dt><dd><time datetime="<?= h($window[$field]) ?>"><?= h((new DateTimeImmutable($window[$field]))->format('M j, Y')) ?></time></dd></div>
                <?php } ?></dl></div>
            <?php } ?>
        </div>
        <?php } ?>
        <ol class="steps">
            <li><h3>Apply for enrollment</h3><p><a href="apply.php">Submit Your Application</a> with your personal and school details. Keep the reference number you receive.</p></li>
            <li><h3>Wait for acceptance</h3><p>The registrar reviews your application. <a href="status.php">Check Your Status</a> to see your student ID once you are accepted.</p></li>
            <li><h3>Create your account</h3><p>Use your student ID, reference number and birthdate to <a href="register.php">Create Your Student Account</a>.</p></li>
            <li><h3>Choose your subjects</h3><p><a href="portal.php">Sign In to the Portal</a>, pick your subjects, review the fees and submit your form for approval.</p></li>
        </ol>
        </div>
    </section>
    <section class="about" id="university" aria-labelledby="about-heading">
        <div class="wrap about-layout">
            <img src="assets/img/library.webp" alt="" width="900" height="600" loading="lazy">
            <div>
                <h2 id="about-heading">About Rizing</h2>
                <p><?= h($school['description']) ?></p>
                <h3>Our vision</h3><p><?= h($school['vision']) ?></p>
                <h3>Our mission</h3><p><?= h($school['mission']) ?></p>
            </div>
        </div>
    </section>
</main>
<footer><div class="wrap"><span>Rizing University</span><span><?= h($school['address']) ?></span><a href="privacy.php">Privacy Notice</a><a href="portal.php">Student &amp; Staff Portal</a></div></footer>
</body></html>
