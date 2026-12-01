<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('faculty');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/faculty_lib.php';

$facultyID = (int)$_SESSION['userID'];
$subject = null;
if (isset($_GET['subject'])) {
    $subject = faculty_subject($conn, $facultyID, (int)$_GET['subject']);
    if (!$subject) {
        notify_user('That subject is not assigned to you.');
        redirect_to('classlist.php');
    }
    $students = faculty_class_list($conn, $subject);
}

// Spreadsheet download. Cells that start like a formula are prefixed so spreadsheet apps show them as text.
if ($subject && ($_GET['format'] ?? '') === 'csv') {
    $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : (string)$v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $subject['subjectcode']) . '-class-list.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // lets Excel read names with accents
    fputcsv($out, ['Student number', 'Last name', 'First name', 'Middle initial', 'Program', 'Year level', 'Email', 'Semester', 'School year', 'Status'], ',', '"', '');
    foreach ($students as $st) {
        fputcsv($out, array_map($cell, [$st['studnum'], $st['lname'], $st['fname'], $st['minitial'], strtoupper($st['course']), $st['yearlvl'],
            $st['emailaddress'], $st['semester'], SCHOOL_YEAR, $st['approved'] ? 'Approved' : 'Pending']), ',', '"', '');
    }
    exit;
}

$pageTitle = $subject ? 'Class List: ' . $subject['subjectcode'] : 'Class Lists';
require __DIR__ . '/../includes/workspace_top.php';

if (!$subject) {
    $subjects = faculty_subjects($conn, $facultyID); ?>
<p>Choose a subject to see the students enrolled for academic year <?= h(SCHOOL_YEAR) ?>.</p>
<div class="scroll"><table><thead><tr><th>Subject</th><th>Semester</th><th>Approved</th><th>Pending</th></tr></thead><tbody>
<?php if (!$subjects) { ?><tr><td colspan="4">The registrar has not assigned any subjects yet.</td></tr><?php } ?>
<?php foreach ($subjects as $s) { ?><tr><td><a href="?subject=<?= (int)$s['ID'] ?>"><?= h($s['subjectcode'] . ' · ' . $s['subjecttitle']) ?></a></td>
<td><?= h($s['semester'] ?: 'Both semesters') ?></td><td><?= (int)$s['approved_count'] ?></td><td><?= (int)$s['pending_count'] ?></td></tr><?php } ?>
</tbody></table></div>
<?php } else {
    $approved = count(array_filter($students, fn($st) => $st['approved'])); ?>
<p class="no-print"><a href="classlist.php">All Class Lists</a></p>
<dl class="class-details">
    <div><dt>Subject</dt><dd><?= h($subject['subjectcode'] . ' · ' . $subject['subjecttitle']) ?></dd></div>
    <div><dt>Instructor</dt><dd><?= h(faculty_name($conn, $facultyID)) ?></dd></div>
    <div><dt>Term</dt><dd><?= h(($subject['semester'] ?: 'Both semesters') . ' · ' . SCHOOL_YEAR) ?></dd></div>
    <div><dt>Meets</dt><dd><?= h(subject_meeting_label($subject)) ?></dd></div>
    <div><dt>Students</dt><dd><?= $approved ?> approved<?= count($students) > $approved ? ' · ' . (count($students) - $approved) . ' pending' : '' ?></dd></div>
</dl>
<?php if ($students) { ?>
<div class="actions no-print">
    <button class="secondary" onclick="window.print()">Print Class List</button>
    <a class="btn secondary" href="?subject=<?= (int)$subject['ID'] ?>&amp;format=csv" download>Download CSV</a>
</div>
<?php } ?>
<div class="scroll"><table><thead><tr><th>#</th><th>Student number</th><th>Name</th><th>Program</th><th>Year level</th><?= $subject['semester'] === '' ? '<th>Semester</th>' : '' ?><th>Email</th><th>Status</th></tr></thead><tbody>
<?php if (!$students) { ?><tr><td colspan="8">No students have enrolled in this subject yet.</td></tr><?php } ?>
<?php foreach ($students as $n => $st) { ?>
<tr><td><?= $n + 1 ?></td><td><?= h($st['studnum']) ?></td><td><?= h($st['lname'] . ', ' . trim($st['fname'] . ' ' . $st['minitial'])) ?></td>
<td><?= h(strtoupper($st['course'])) ?></td><td><?= h($st['yearlvl']) ?></td><?= $subject['semester'] === '' ? '<td>' . h($st['semester']) . '</td>' : '' ?>
<td><?= $st['emailaddress'] ? '<a href="mailto:' . h($st['emailaddress']) . '">' . h($st['emailaddress']) . '</a>' : '—' ?></td>
<td><span class="status<?= $st['approved'] ? ' approved' : '' ?>"><?= $st['approved'] ? 'Approved' : 'Pending' ?></span></td></tr>
<?php } ?></tbody></table></div>
<?php if ($students && count($students) > $approved) { ?><p>Pending students have submitted a form that the registrar hasn’t approved yet. They may still change their subjects.</p><?php } ?>
<?php }
require __DIR__ . '/../includes/workspace_bottom.php'; ?>
