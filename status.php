<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/admissions.php';

const STATUS_LOOKUP_KEY = 'application-status';

// Just submitted from apply.php in this browser.
$submitted = $_SESSION['application_reference'] ?? null;
unset($_SESSION['application_reference']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reference = normalize_reference((string)($_POST['reference'] ?? ''));
    $birthdate = trim((string)($_POST['bdate'] ?? ''));
    if (!csrf_valid()) {
        notify_user('Your session expired. Please try again.');
    } elseif (lookup_blocked($conn, STATUS_LOOKUP_KEY)) {
        notify_user('Too many attempts. Please wait 15 minutes and try again.');
    } elseif (!find_application($conn, $reference, $birthdate)) {
        lookup_failed($conn, STATUS_LOOKUP_KEY);
        notify_user('We couldn’t find an application with that reference number and birthdate.');
    } else {
        $_SESSION['viewing_application'] = [$reference, $birthdate];
    }
    redirect_to('status.php');
}

$application = null;
if (isset($_SESSION['viewing_application'])) {
    $application = find_application($conn, ...$_SESSION['viewing_application']);
}

$pageTitle = 'Application Status';
$pageIntro = 'Enter the reference number you received when you applied and your birthdate.';
require __DIR__ . '/includes/public_form_top.php';
?>
<?php if ($submitted) { ?>
<section class="feature enrollment-focus application-receipt">
    <div><h2>Application submitted</h2></div>
    <p>Your reference number is</p>
    <p class="reference-number"><?= h($submitted) ?></p>
    <p>Write it down or print this page. You need it with your birthdate to check your status and, once accepted, to create your student account.</p>
    <button class="btn no-print" onclick="window.print()">Print Reference</button>
</section>
<?php } ?>

<?php if ($application) {
    $status = $application['status']; ?>
<section class="application-result status-<?= h($status) ?>" aria-labelledby="result-title">
    <h2 id="result-title"><?= h(APPLICATION_STATUSES[$status] ?? $status) ?></h2>
    <dl>
        <div><dt>Applicant</dt><dd><?= h($application['fname'] . ' ' . $application['lname']) ?></dd></div>
        <div><dt>Program</dt><dd><?= h($application['course_title'] ?: strtoupper($application['course'])) ?></dd></div>
        <div><dt>Reference</dt><dd><?= h($application['reference']) ?></dd></div>
        <div><dt>Submitted</dt><dd><?= h((new DateTimeImmutable($application['submitted_at']))->format('F j, Y')) ?></dd></div>
        <?php if ($status === 'accepted') { ?><div><dt>Student ID</dt><dd class="student-id"><?= h($application['studnum']) ?></dd></div><?php } ?>
    </dl>
    <?php if ($status === 'pending') { ?>
        <p>The registrar is reviewing your application. Check back here for the result.</p>
    <?php } elseif ($status === 'declined') { ?>
        <p>Your application was not accepted.<?= $application['decision_note'] !== '' ? ' Registrar’s note: ' . h($application['decision_note']) : '' ?></p>
        <p>You may <a href="apply.php">submit a new application</a> or contact the registrar.</p>
    <?php } elseif (application_account_ready($application)) { ?>
        <p>Your student account is ready. Sign in with your student ID and the password you chose.</p>
        <a class="btn" href="portal.php">Portal Sign In</a>
    <?php } else { ?>
        <p>Welcome to Rizing University. Use your student ID to create your student account, then sign in to choose your subjects.</p>
        <a class="btn" href="register.php?id=<?= h(rawurlencode($application['studnum'])) ?>">Create Your Student Account</a>
    <?php } ?>
</section>
<?php } ?>

<form class="stack no-print" method="post"><?= csrf_field() ?>
<label for="reference">Reference number</label>
<input id="reference" name="reference" required maxlength="20" autocapitalize="characters" spellcheck="false" placeholder="APP-XXXXXXXX" value="<?= h($submitted ?? ($application['reference'] ?? '')) ?>">
<label for="bdate">Birthdate</label>
<input id="bdate" name="bdate" type="date" required value="<?= h($application['birthdate'] ?? '') ?>">
<div class="actions"><button name="check">Check Status</button></div>
</form>
</main></body></html>
