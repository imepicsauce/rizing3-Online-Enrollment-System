<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/settings.php';

const OFFERED = "s.course_con IN (SELECT course_code FROM courses_tbl WHERE is_offered=1)";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Return to the same filtered view after saving.
    $back = 'faculty.php' . (preg_match('/^\?[\w%=&+.\- ]*$/', $_POST['back'] ?? '') ? $_POST['back'] : '');
    if (!csrf_valid()) { notify_user('Session expired. Please try again.'); }
    elseif (isset($_POST['create'])) {
        $name = trim($_POST['name'] ?? '');
        $login = trim($_POST['login'] ?? '');
        $pass = $_POST['password'] ?? '';
        if (!$name || !$login || strlen($pass) < 10) { notify_user('Enter a name, username, and password of at least 10 characters.'); }
        else {
            try {
                $hash = password_make($pass);
                $stmt = $conn->prepare("INSERT INTO usertbl (fullname, username, password, user_type) VALUES (?,?,?,'faculty')");
                $stmt->bind_param('sss',$name,$login,$hash);
                $stmt->execute();
                notify_user('Faculty account created.',true);
            } catch (mysqli_sql_exception $e) { notify_user('Could not create account. Check the username and details.'); }
        }
    } else {
        // Many rows from the table (assign[subject]=faculty), or one subject/faculty pair.
        $requested = isset($_POST['assign']) && is_array($_POST['assign']) ? $_POST['assign'] : [($_POST['subject'] ?? 0) => ($_POST['faculty'] ?? 0)];
        $current = array_column($conn->query('SELECT subjectID, facultyID FROM faculty_subject')->fetch_all(MYSQLI_ASSOC), 'facultyID', 'subjectID');
        $remove = $conn->prepare('DELETE FROM faculty_subject WHERE subjectID=?');
        $assign = $conn->prepare("INSERT INTO faculty_subject (subjectID,facultyID) SELECT s.ID,u.ID FROM subjecttbl s JOIN usertbl u ON u.ID=? AND u.user_type='faculty' WHERE s.ID=? AND " . OFFERED . " ON DUPLICATE KEY UPDATE facultyID=VALUES(facultyID)");
        $changed = 0;
        $conn->begin_transaction();
        foreach ($requested as $subject => $faculty) {
            [$subject, $faculty] = [(int)$subject, (int)$faculty];
            if ($subject <= 0 || (int)($current[$subject] ?? 0) === $faculty) { continue; }
            $stmt = $faculty === 0 ? $remove : $assign;
            $faculty === 0 ? $stmt->bind_param('i', $subject) : $stmt->bind_param('ii', $faculty, $subject);
            $stmt->execute();
            $changed += $stmt->affected_rows > 0 ? 1 : 0;
        }
        $conn->commit();
        notify_user($changed === 0 ? 'No assignment changed.' : ($changed === 1 ? 'Assignment updated.' : "$changed assignments updated."), $changed > 0);
    }
    redirect_to($back);
}

$staff = $conn->query("SELECT u.ID, u.fullname, u.username, COUNT(s.ID) AS subjects, COALESCE(SUM(s.numofunits),0) AS units
    FROM usertbl u LEFT JOIN faculty_subject f ON f.facultyID=u.ID
    LEFT JOIN subjecttbl s ON s.ID=f.subjectID AND s.semester<>'Archived' AND " . OFFERED . "
    WHERE u.user_type='faculty' GROUP BY u.ID ORDER BY u.fullname")->fetch_all(MYSQLI_ASSOC);
$programs = array_column($conn->query("SELECT course_code FROM courses_tbl WHERE is_offered=1 ORDER BY course_code")->fetch_all(MYSQLI_ASSOC), 'course_code');

// One program at a time keeps the table short. 'all' shows every program.
$program = $_GET['program'] ?? ($programs[0] ?? '');
if ($program !== 'all' && !in_array($program, $programs, true)) { $program = $programs[0] ?? 'all'; }
$semester = in_array($_GET['semester'] ?? '', SEMESTERS, true) ? $_GET['semester'] : '';
$teacher = $_GET['teacher'] ?? '';
$teacher = $teacher === 'none' || (ctype_digit($teacher) && in_array((int)$teacher, array_map('intval', array_column($staff, 'ID')), true)) ? $teacher : '';

$where = [OFFERED, "s.semester<>'Archived'"];
$types = '';
$params = [];
if ($program !== 'all') { $where[] = 's.course_con=?'; $types .= 's'; $params[] = $program; }
if ($semester !== '') { $where[] = "(s.semester=? OR s.semester='')"; $types .= 's'; $params[] = $semester; }
if ($teacher === 'none') { $where[] = 'f.facultyID IS NULL'; }
elseif ($teacher !== '') { $where[] = 'f.facultyID=?'; $types .= 'i'; $params[] = (int)$teacher; }
$stmt = $conn->prepare("SELECT s.ID, s.subjectcode, s.subjecttitle, s.course_con, s.semester, s.day, s.time, s.numofunits, f.facultyID
    FROM subjecttbl s LEFT JOIN faculty_subject f ON f.subjectID=s.ID WHERE " . implode(' AND ', $where) . " ORDER BY s.course_con, s.semester, s.subjectcode");
if ($params) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$subjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$unassigned = count(array_filter($subjects, fn($s) => !$s['facultyID']));
$query = '?' . http_build_query(array_filter(['program' => $program, 'semester' => $semester, 'teacher' => $teacher], 'strlen'));

$pageTitle = 'Faculty access';
require __DIR__ . '/../includes/workspace_top.php';
?>
<p>Faculty can view schedules and class lists for assigned subjects. Only registrars can manage records or approve enrollments.</p>

<h2>Teaching assignments</h2>
<form class="toolbar registrar-filters" method="get">
<label>Program <select name="program"><option value="all"<?= $program === 'all' ? ' selected' : '' ?>>All programs</option>
<?php foreach ($programs as $code) { ?><option value="<?= h($code) ?>"<?= $code === $program ? ' selected' : '' ?>><?= h(strtoupper($code)) ?></option><?php } ?></select></label>
<label>Semester <select name="semester"><option value="">Both semesters</option>
<?php foreach (SEMESTERS as $term) { ?><option<?= $term === $semester ? ' selected' : '' ?>><?= h($term) ?></option><?php } ?></select></label>
<label>Instructor <select name="teacher"><option value="">Anyone</option><option value="none"<?= $teacher === 'none' ? ' selected' : '' ?>>Unassigned only</option>
<?php foreach ($staff as $person) { ?><option value="<?= (int)$person['ID'] ?>"<?= $teacher === (string)$person['ID'] ? ' selected' : '' ?>><?= h($person['fullname']) ?></option><?php } ?></select></label>
<button>Show subjects</button><?php if ($semester !== '' || $teacher !== '') { ?><a href="faculty.php?program=<?= h(rawurlencode($program)) ?>">Clear filters</a><?php } ?>
</form>

<form method="post" class="assignment-sheet"><?= csrf_field() ?><input type="hidden" name="back" value="<?= h($query) ?>">
<p class="assignment-count"><?= count($subjects) ?> <?= count($subjects) === 1 ? 'subject' : 'subjects' ?><?= $unassigned ? " · <strong>$unassigned unassigned</strong>" : '' ?></p>
<div class="scroll"><table><thead><tr><th>Subject</th><th>Program</th><th>Semester</th><th>Meets</th><th>Instructor</th></tr></thead><tbody>
<?php if (!$subjects) { ?><tr><td colspan="5">No subjects match these filters.</td></tr><?php } ?>
<?php foreach ($subjects as $s) { ?>
<tr<?= $s['facultyID'] ? '' : ' class="unassigned"' ?>><td><label for="assign-<?= (int)$s['ID'] ?>"><?= h($s['subjectcode']) ?> · <?= h($s['subjecttitle']) ?></label></td>
<td><?= h(strtoupper($s['course_con'])) ?></td><td><?= h($s['semester'] ?: 'Both') ?></td>
<td class="nowrap"><?= h(trim($s['day'] . ' ' . $s['time']) ?: 'To be announced') ?></td>
<td><select id="assign-<?= (int)$s['ID'] ?>" name="assign[<?= (int)$s['ID'] ?>]"><option value="0">Unassigned</option>
<?php foreach ($staff as $person) { ?><option value="<?= (int)$person['ID'] ?>"<?= $person['ID'] == $s['facultyID'] ? ' selected' : '' ?>><?= h($person['fullname']) ?></option><?php } ?>
</select></td></tr>
<?php } ?></tbody></table></div>
<?php if ($subjects) { ?><div class="save-bar"><span id="pending-changes" aria-live="polite">Change any instructor, then save once.</span><button name="save">Save assignments</button></div><?php } ?>
</form>

<h2>Faculty members</h2>
<div class="scroll"><table><thead><tr><th>Name</th><th>Username</th><th>Current subjects</th><th>Units</th></tr></thead><tbody>
<?php if (!$staff) { ?><tr><td colspan="4">No faculty accounts yet.</td></tr><?php } ?>
<?php foreach ($staff as $person) { ?><tr><td><a href="?program=all&amp;teacher=<?= (int)$person['ID'] ?>"><?= h($person['fullname']) ?></a></td><td><?= h($person['username']) ?></td><td><?= (int)$person['subjects'] ?></td><td><?= (int)$person['units'] ?></td></tr><?php } ?>
</tbody></table></div>
<details class="add-faculty"<?= $staff ? '' : ' open' ?>><summary>Add faculty member</summary>
<form class="toolbar registrar-filters" method="post"><?= csrf_field() ?><input type="hidden" name="back" value="<?= h($query) ?>">
<label>Full name <input name="name" required maxlength="100"></label><label>Username <input name="login" maxlength="50" required></label>
<label>Password <input type="password" name="password" minlength="10" required autocomplete="new-password"></label><button name="create">Add faculty</button></form>
</details>
<script>
// Count unsaved instructor changes so the registrar knows to save.
const selects = [...document.querySelectorAll('.assignment-sheet select')];
const note = document.getElementById('pending-changes');
selects.forEach(select => select.addEventListener('change', () => {
    const changed = selects.filter(s => !s.options[s.selectedIndex].defaultSelected && !(s.selectedIndex === 0 && ![...s.options].some(o => o.defaultSelected))).length;
    note.textContent = changed ? changed + (changed === 1 ? ' unsaved change' : ' unsaved changes') : 'Change any instructor, then save once.';
    note.classList.toggle('has-changes', changed > 0);
}));
</script>
<?php require __DIR__ . '/../includes/workspace_bottom.php'; ?>
