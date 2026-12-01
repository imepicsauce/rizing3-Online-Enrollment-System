<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('faculty');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/faculty_lib.php';

$facultyID = (int)$_SESSION['userID'];
$semester = faculty_requested_term(term_windows($conn));
$subjects = array_filter(faculty_subjects($conn, $facultyID), fn($s) => subject_in_term($s, $semester));
[$meetings, $unplaced, $conflicts] = faculty_week($subjects);

// Grid bounds: whole hours around the classes, at least 7 AM to 6 PM. One grid row per 30 minutes.
$first = min(7 * 60, ...array_map(fn($m) => intdiv($m['start'], 60) * 60, $meetings ?: [['start' => 420]]));
$last = max(18 * 60, ...array_map(fn($m) => (int)ceil($m['end'] / 60) * 60, $meetings ?: [['end' => 1080]]));
$days = in_array(6, array_column($meetings, 'day'), true) ? 7 : 6;
$row = fn($minutes) => intdiv($minutes - $first, 30) + 2;

// Overlapping classes share their column side by side.
$lanes = [];
foreach ($meetings as $i => $m) {
    $taken = [];
    foreach ($meetings as $j => $other) {
        if ($j < $i && $other['day'] === $m['day'] && $other['start'] < $m['end'] && $m['start'] < $other['end']) { $taken[] = $lanes[$j]; }
    }
    for ($lane = 0; in_array($lane, $taken, true); $lane++);
    $lanes[$i] = $lane;
}

$pageTitle = 'Weekly Schedule';
require __DIR__ . '/../includes/workspace_top.php';
?>
<nav class="term-switch no-print" aria-label="Semester">
<?php foreach (SEMESTERS as $term) { ?><a href="?sem=<?= h(rawurlencode($term)) ?>"<?= $term === $semester ? ' aria-current="page"' : '' ?>><?= h($term) ?></a><?php } ?>
</nav>
<div class="actions no-print"><button class="secondary" onclick="window.print()">Print Schedule</button></div>
<p class="print-heading"><b>Instructor:</b> <?= h(faculty_name($conn, $facultyID)) ?> · <b>Semester:</b> <?= h($semester . ' ' . SCHOOL_YEAR) ?></p>

<?php if ($conflicts) { ?>
<div class="enrollment-context attention" role="alert"><strong>Schedule conflict</strong>
<?php foreach ($conflicts as $pair) { ?><p><?= h(conflict_sentence($pair)) ?> Ask the registrar to move one of them.</p><?php } ?></div>
<?php } ?>

<?php if (!$subjects) { ?>
<p>You have no subjects assigned for <?= h($semester) ?>.</p>
<?php } else { ?>
<div class="scroll tt-wrap"><div class="timetable" style="--days:<?= $days ?>;--rows:<?= ($last - $first) / 30 ?>">
<?php for ($d = 0; $d < $days; $d++) { ?><div class="tt-day" style="grid-column:<?= $d + 2 ?>" aria-hidden="true"><?= h(substr(WEEKDAYS[$d], 0, 3)) ?></div><?php } ?>
<?php for ($t = $first; $t < $last; $t += 60) { ?>
<div class="tt-hour" style="grid-row:<?= $row($t) ?> / span 2" aria-hidden="true"><?= h(format_minutes($t)) ?></div>
<div class="tt-line" style="grid-row:<?= $row($t) ?>" aria-hidden="true"></div>
<?php } ?>
<?php foreach ($meetings as $i => $m) {
    $s = $m['subject'];
    $laneCount = 1 + max(0, ...array_map(fn($j) => $meetings[$j]['day'] === $m['day'] && $meetings[$j]['start'] < $m['end'] && $m['start'] < $meetings[$j]['end'] ? $lanes[$j] : 0, array_keys($meetings))); ?>
<div class="tt-class<?= $m['conflict'] ? ' conflict' : '' ?>" style="grid-column:<?= $m['day'] + 2 ?>;grid-row:<?= $row(intdiv($m['start'], 30) * 30) ?> / <?= $row((int)ceil($m['end'] / 30) * 30) ?>;--lane:<?= $lanes[$i] ?>;--lanes:<?= $laneCount ?>">
<span class="visually-hidden"><?= h(WEEKDAYS[$m['day']]) ?>,</span>
<strong><?= h($s['subjectcode']) ?></strong>
<span><?= h(format_minutes($m['start']) . '–' . format_minutes($m['end'])) ?></span>
<span><?= h(trim($s['room']) ?: 'Room to be announced') ?></span>
<a class="no-print" href="classlist.php?subject=<?= (int)$s['ID'] ?>"><?= (int)$s['approved_count'] ?> <?= $s['approved_count'] == 1 ? 'student' : 'students' ?><span class="visually-hidden"> in <?= h($s['subjectcode']) ?></span></a>
</div>
<?php } ?>
</div></div>
<?php // Phones get a list by day instead of the grid. ?>
<div class="day-list">
<?php foreach (array_unique(array_column($meetings, 'day')) as $day) { ?>
<section><h2><?= h(WEEKDAYS[$day]) ?></h2><ul>
<?php foreach ($meetings as $m) { if ($m['day'] !== $day) { continue; } $s = $m['subject']; ?>
<li<?= $m['conflict'] ? ' class="conflict"' : '' ?>><span class="when"><?= h(format_minutes($m['start']) . '–' . format_minutes($m['end'])) ?></span>
<strong><?= h($s['subjectcode']) ?></strong> <?= h($s['subjecttitle']) ?>
<span class="where"><?= h(trim($s['room']) ?: 'Room to be announced') ?><?= $m['conflict'] ? ' · Overlaps another class' : '' ?> · <a href="classlist.php?subject=<?= (int)$s['ID'] ?>"><?= (int)$s['approved_count'] ?> <?= $s['approved_count'] == 1 ? 'student' : 'students' ?></a></span></li>
<?php } ?></ul></section>
<?php } ?>
</div>
<?php } ?>

<?php if ($unplaced) { ?>
<h2>Not on the grid yet</h2>
<p>The registrar hasn’t set a day and time that can be placed on the week for these subjects.</p>
<div class="scroll"><table><thead><tr><th>Subject</th><th>Day</th><th>Time</th><th>Room</th></tr></thead><tbody>
<?php foreach ($unplaced as $s) { ?><tr><td><?= h($s['subjectcode'] . ' · ' . $s['subjecttitle']) ?></td>
<?php foreach (['day', 'time', 'room'] as $field) { ?><td><?= h(trim($s[$field]) ?: 'To be announced') ?></td><?php } ?></tr><?php } ?>
</tbody></table></div>
<?php } ?>
<?php require __DIR__ . '/../includes/workspace_bottom.php'; ?>
