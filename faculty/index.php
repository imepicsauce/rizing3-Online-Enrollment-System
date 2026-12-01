<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('faculty');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/faculty_lib.php';
require_once __DIR__ . '/../includes/student_enrollment_terms.php';

$facultyID = (int)$_SESSION['userID'];
$subjects = faculty_subjects($conn, $facultyID);
$windows = term_windows($conn);
$semester = faculty_featured_term($windows);
$window = $windows[$semester] ?? null;
$phase = enrollment_phase($window);

$termSubjects = array_values(array_filter($subjects, fn($s) => subject_in_term($s, $semester)));
$units = array_sum(array_map(fn($s) => (int)$s['numofunits'], $termSubjects));
$approved = array_sum(array_column($termSubjects, 'approved_count'));
$pending = array_sum(array_column($termSubjects, 'pending_count'));

// Things the faculty member should raise with the registrar.
$attention = [];
foreach ($subjects as $s) {
    if ($s['semester'] !== 'Archived' && ($missing = subject_missing_schedule($s))) {
        $attention[] = $s['subjectcode'] . ' has no ' . implode(', ', $missing) . ' yet.';
    }
}
foreach (SEMESTERS as $term) {
    [, , $conflicts] = faculty_week(array_filter($subjects, fn($s) => subject_in_term($s, $term)));
    foreach ($conflicts as $pair) { $attention[] = $term . ': ' . conflict_sentence($pair); }
}
$attention = array_unique($attention);

$pageTitle = 'Teaching overview';
require __DIR__ . '/../includes/workspace_top.php';
?>
<section class="feature enrollment-focus">
    <div><h2><?= h($semester) ?></h2><span class="term-state"><?= h($phase === 'Awaiting schedule' ? 'Enrollment dates not published' : 'Enrollment: ' . $phase) ?></span></div>
    <p><?= h(student_term_timing(['window' => $window, 'phase' => $phase])) ?></p>
    <?php if ($window) { ?><p>Adjustment period starts <?= h((new DateTimeImmutable($window['adjustment']))->format('F j, Y')) ?>. Class lists update as students submit forms and the registrar approves them.</p><?php } ?>
    <a class="btn" href="schedule.php?sem=<?= h(rawurlencode($semester)) ?>">View weekly schedule</a>
</section>

<dl class="stats" aria-label="<?= h($semester) ?> teaching load">
    <div><dt>Subjects this semester</dt><dd><?= count($termSubjects) ?></dd></div>
    <div><dt>Teaching units</dt><dd><?= $units ?></dd></div>
    <div><dt>Approved students</dt><dd><?= $approved ?></dd></div>
    <div><dt>Awaiting registrar approval</dt><dd><?= $pending ?></dd></div>
</dl>
<?php if (!$termSubjects && $subjects) { ?><p>You have no subjects assigned for <?= h($semester) ?>. Your other subjects are listed below.</p><?php } ?>

<?php if ($attention) { ?>
<section class="enrollment-context attention" aria-labelledby="attention-title">
    <h2 id="attention-title">Check with the registrar</h2>
    <ul><?php foreach ($attention as $line) { ?><li><?= h($line) ?></li><?php } ?></ul>
</section>
<?php } ?>

<h2>My subjects</h2>
<p>Student counts are for academic year <?= h(SCHOOL_YEAR) ?>. Pending students have submitted a form the registrar hasn’t approved yet.</p>
<div class="scroll"><table><thead><tr><th>Subject</th><th>Program</th><th>Semester</th><th>Units</th><th>Meets</th><th>Students</th><th><span class="visually-hidden">Class list</span></th></tr></thead><tbody>
<?php if (!$subjects) { ?><tr><td colspan="7">The registrar has not assigned any subjects yet.</td></tr><?php } ?>
<?php foreach ($subjects as $s) { ?>
<tr><td><?= h($s['subjectcode'] . ' · ' . $s['subjecttitle']) ?></td><td><?= h(strtoupper($s['course_con'])) ?></td>
<td><?= h($s['semester'] ?: 'Both semesters') ?></td><td><?= (int)$s['numofunits'] ?></td><td><?= h(subject_meeting_label($s)) ?></td>
<td class="nowrap"><?= (int)$s['approved_count'] ?> approved<?= $s['pending_count'] ? ' · ' . (int)$s['pending_count'] . ' pending' : '' ?></td>
<td class="nowrap"><a href="classlist.php?subject=<?= (int)$s['ID'] ?>">Class list<span class="visually-hidden"> for <?= h($s['subjectcode']) ?></span></a></td></tr>
<?php } ?></tbody></table></div>
<?php require __DIR__ . '/../includes/workspace_bottom.php'; ?>
