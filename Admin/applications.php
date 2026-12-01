<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/admissions.php';
ensure_admissions($conn);

$status = array_key_exists($_GET['status'] ?? '', APPLICATION_STATUSES) || ($_GET['status'] ?? '') === 'all' ? $_GET['status'] : 'pending';
$search = is_string($_GET['q'] ?? '') ? trim($_GET['q'] ?? '') : '';
$listUrl = 'applications.php?' . http_build_query(['status' => $status, 'q' => $search]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['application'] ?? 0);
    if (!csrf_valid()) {
        notify_user('Your session expired. Please try again.');
    } elseif (isset($_POST['accept'])) {
        $yearLevel = trim((string)($_POST['yearlevel'] ?? ''));
        if ($yearLevel === '' || preg_match('/.{51}/us', $yearLevel)) {
            notify_user('Enter a year level and section of up to 50 characters, for example I-1.');
        } else {
            try {
                $studentID = accept_application($conn, $id, $yearLevel);
                notify_user("Application accepted. Student ID $studentID was issued. The applicant can now create their student account.", true);
            } catch (DomainException | OverflowException $error) {
                notify_user($error->getMessage());
            } catch (mysqli_sql_exception $error) {
                error_log(sprintf('Accepting application %d failed (MySQL %d)', $id, $error->getCode()));
                notify_user('The application could not be accepted. Reference: APP-' . $error->getCode() . '.');
            }
        }
    } elseif (isset($_POST['decline'])) {
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255);
        $declined = decline_application($conn, $id, $note);
        notify_user($declined ? 'Application marked as not accepted.' : 'That application was already decided.', $declined);
    }
    redirect_to($listUrl);
}

$counts = array_column($conn->query('SELECT status, COUNT(*) n FROM applications GROUP BY status')->fetch_all(MYSQLI_ASSOC), 'n', 'status');
$like = '%' . $search . '%';
$stmt = $conn->prepare("SELECT a.*, c.course_title FROM applications a LEFT JOIN courses_tbl c ON c.course_code=a.course
    WHERE (?='all' OR a.status=?) AND (?='' OR CONCAT(a.fname,' ',a.lname) LIKE ? OR a.reference LIKE ? OR a.studnum LIKE ?)
    ORDER BY a.status='pending' DESC, a.submitted_at " . ($status === 'pending' ? 'ASC' : 'DESC') . " LIMIT 200");
$stmt->bind_param('ssssss', $status, $status, $search, $like, $like, $like);
$stmt->execute();
$applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$labels = ['fname' => 'First name', 'minitial' => 'Middle initial', 'lname' => 'Last name', 'gender' => 'Gender', 'bdate' => 'Birthdate',
    'cstatus' => 'Civil status', 'bplace' => 'Birthplace', 'address' => 'Address', 'cnumber' => 'Contact number', 'email' => 'Email',
    'fathername' => 'Father', 'mothername' => 'Mother', 'guardianname' => 'Guardian', 'elemschool' => 'Elementary school',
    'yrgradelem' => 'Year graduated (elementary)', 'hschool' => 'High school', 'yrgradhs' => 'Year graduated (high school)',
    'lastschool' => 'Last school attended', 'yrlast' => 'Year attended', 'address2' => 'Last school address'];

$pageTitle = 'Enrollment Applications';
require __DIR__ . '/../includes/workspace_top.php';
?>
<p>Applicants can’t create a student account until you accept them. Accepting issues a student ID. The applicant then sees it on the Application status page and creates their account.</p>
<form method="get" class="toolbar registrar-filters">
<label>Status<select name="status">
<?php foreach (APPLICATION_STATUSES + ['all' => 'All applications'] as $key => $label) { ?><option value="<?= $key ?>"<?= $key === $status ? ' selected' : '' ?>><?= h($label) ?><?= isset($counts[$key]) ? ' (' . (int)$counts[$key] . ')' : '' ?></option><?php } ?>
</select></label>
<label>Name, reference or student ID<input type="search" name="q" value="<?= h($search) ?>"></label>
<button>Apply Filters</button><a href="applications.php">Reset</a></form>

<p><?= count($applications) ?> <?= count($applications) === 1 ? 'application' : 'applications' ?></p>
<?php if (!$applications) { ?><p><?= $status === 'pending' ? 'No applications are waiting for review.' : 'No applications match these filters.' ?></p><?php } ?>
<?php foreach ($applications as $a) {
    $details = (array)json_decode($a['details'], true); ?>
<article class="application-card" id="application-<?= (int)$a['ID'] ?>">
    <header>
        <div><h2><?= h($a['lname'] . ', ' . $a['fname']) ?></h2>
        <p><?= h($a['course_title'] ?: strtoupper($a['course'])) ?> · <?= h($a['reference']) ?> · Applied <?= h((new DateTimeImmutable($a['submitted_at']))->format('M j, Y')) ?></p></div>
        <span class="status<?= $a['status'] === 'accepted' ? ' approved' : '' ?>"><?= h(APPLICATION_STATUSES[$a['status']] ?? $a['status']) ?><?= $a['studnum'] ? ' · ' . h($a['studnum']) : '' ?></span>
    </header>
    <details><summary>Applicant Details</summary>
    <dl><?php foreach ($labels as $key => $label) { if (($details[$key] ?? '') === '') { continue; } ?><div><dt><?= h($label) ?></dt><dd><?= h($details[$key]) ?></dd></div><?php } ?></dl>
    </details>
    <?php if ($a['status'] === 'declined' && $a['decision_note'] !== '') { ?><p>Note to applicant: <?= h($a['decision_note']) ?></p><?php } ?>
    <?php if ($a['status'] === 'pending') { ?>
    <div class="application-actions">
        <form method="post" action="<?= h($listUrl) ?>"><?= csrf_field() ?><input type="hidden" name="application" value="<?= (int)$a['ID'] ?>">
            <label>Year level and section <input name="yearlevel" value="I-1" required maxlength="50"></label>
            <button name="accept">Accept and Issue Student ID</button>
        </form>
        <details class="confirm-action"><summary>Don’t Accept</summary>
        <form method="post" action="<?= h($listUrl) ?>"><?= csrf_field() ?><input type="hidden" name="application" value="<?= (int)$a['ID'] ?>">
            <label>Note to the applicant (optional) <input name="note" maxlength="255"></label>
            <button name="decline" class="secondary">Mark as Not Accepted</button>
        </form></details>
    </div>
    <?php } ?>
</article>
<?php } ?>
<?php require __DIR__ . '/../includes/workspace_bottom.php'; ?>
