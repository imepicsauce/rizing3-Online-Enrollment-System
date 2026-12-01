<?php
// Shared queries and schedule parsing for the faculty portal.
require_once __DIR__ . '/enrollment_calendar.php';

const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

// A subject meets in a semester when it is listed for that semester or for both ('').
// Archived subjects never match a current enrollment form.
const FACULTY_TERM_MATCH = "(s.semester = '' OR ss.semester = s.semester)";

// Every subject assigned to this faculty member in an offered program, with this school year's enrollment counts.
function faculty_subjects(mysqli $conn, int $facultyID): array {
    $year = SCHOOL_YEAR;
    $stmt = $conn->prepare("SELECT s.ID, s.subjectcode, s.subjecttitle, s.course_con, s.semester, s.day, s.time, s.room, s.numofunits,
            COALESCE(SUM(ss.approved = 1), 0) AS approved_count, COALESCE(SUM(ss.approved = 0), 0) AS pending_count
        FROM subjecttbl s
        JOIN faculty_subject f ON f.subjectID = s.ID
        LEFT JOIN student_subject ss ON ss.school_year = ? AND FIND_IN_SET(s.subjectcode, ss.subjects) AND " . FACULTY_TERM_MATCH . "
        WHERE f.facultyID = ? AND s.course_con IN (SELECT course_code FROM courses_tbl WHERE is_offered = 1)
        GROUP BY s.ID ORDER BY s.subjectcode");
    $stmt->bind_param('si', $year, $facultyID);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// One assigned subject, or null when it is not this faculty member's.
function faculty_subject(mysqli $conn, int $facultyID, int $subjectID): ?array {
    foreach (faculty_subjects($conn, $facultyID) as $subject) {
        if ((int)$subject['ID'] === $subjectID) { return $subject; }
    }
    return null;
}

// Students who listed this subject on a form for the current school year. Approved students first.
function faculty_class_list(mysqli $conn, array $subject): array {
    $year = SCHOOL_YEAR;
    $stmt = $conn->prepare("SELECT st.studnum, st.lname, st.fname, st.minitial, st.course, st.yearlvl, st.emailaddress, ss.semester, ss.approved
        FROM student_subject ss
        JOIN studenttbl st ON st.studnum = ss.studentID
        JOIN subjecttbl s ON s.ID = ?
        WHERE ss.school_year = ? AND FIND_IN_SET(s.subjectcode, ss.subjects) AND " . FACULTY_TERM_MATCH . "
        ORDER BY ss.approved DESC, st.lname, st.fname, st.studnum");
    $id = (int)$subject['ID'];
    $stmt->bind_param('is', $id, $year);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// The semester faculty most likely care about: an open one, then the next to open, then the latest to close.
function faculty_featured_term(array $windows): string {
    foreach (SEMESTERS as $semester) {
        if (enrollment_open($windows[$semester] ?? null)) { return $semester; }
    }
    $upcoming = array_filter(SEMESTERS, fn($s) => enrollment_phase($windows[$s] ?? null) === 'Upcoming');
    if ($upcoming) {
        usort($upcoming, fn($a, $b) => strcmp($windows[$a]['starts'], $windows[$b]['starts']));
        return $upcoming[0];
    }
    $closed = array_filter(SEMESTERS, fn($s) => isset($windows[$s]));
    if ($closed) {
        usort($closed, fn($a, $b) => strcmp($windows[$b]['ends'], $windows[$a]['ends']));
        return $closed[0];
    }
    return SEMESTERS[0];
}

function subject_in_term(array $subject, string $semester): bool {
    return $subject['semester'] === '' || $subject['semester'] === $semester;
}

function subject_meeting_label(array $subject): string {
    $parts = array_filter([trim($subject['day']), trim($subject['time']), trim($subject['room'])], 'strlen');
    return $parts ? implode(' · ', $parts) : 'To be announced';
}

function subject_missing_schedule(array $subject): array {
    $missing = [];
    foreach (['day' => 'day', 'time' => 'time', 'room' => 'room'] as $field => $label) {
        if (trim($subject[$field]) === '') { $missing[] = $label; }
    }
    return $missing;
}

// "Monday", "Mon/Wed", "Tue, Thu", "MWF", "TTh" -> weekday indexes (0 = Monday).
function parse_meeting_days(string $text): array {
    $text = trim($text);
    if ($text === '') { return []; }
    $names = ['mon' => 0, 'tue' => 1, 'tues' => 1, 'wed' => 2, 'thu' => 3, 'thur' => 3, 'thurs' => 3, 'fri' => 4, 'sat' => 5, 'sun' => 6];
    foreach (WEEKDAYS as $i => $day) { $names[strtolower($day)] = $i; }
    $days = [];
    foreach (preg_split('/\s*(?:,|\/|&|\band\b|\s)\s*/i', $text, -1, PREG_SPLIT_NO_EMPTY) as $token) {
        $key = strtolower(rtrim($token, '.'));
        if (isset($names[$key])) { $days[] = $names[$key]; continue; }
        // Compact registrar shorthand such as MWF, TTh or MWThSa.
        if (!preg_match('/^(?:Th|Sa|Su|M|T|W|F|S)+$/', $token)) { return []; }
        preg_match_all('/Th|Sa|Su|M|T|W|F|S/', $token, $letters);
        $map = ['M' => 0, 'T' => 1, 'W' => 2, 'Th' => 3, 'F' => 4, 'S' => 5, 'Sa' => 5, 'Su' => 6];
        foreach ($letters[0] as $letter) { $days[] = $map[$letter]; }
    }
    $days = array_values(array_unique($days));
    sort($days);
    return $days;
}

// "08:00–11:00", "8:00 AM - 11:30 AM", "1-4pm" -> [start, end] in minutes after midnight, or null.
function parse_meeting_time(string $text): ?array {
    if (!preg_match('/^\s*(\d{1,2})(?:[:.](\d{2}))?\s*([ap])?\.?m?\.?\s*(?:-|–|—|to)\s*(\d{1,2})(?:[:.](\d{2}))?\s*([ap])?\.?m?\.?\s*$/iu', $text, $m)) {
        return null;
    }
    [$h1, $m1, $p1, $h2, $m2, $p2] = [(int)$m[1], (int)($m[2] ?: 0), strtolower($m[3] ?? ''), (int)$m[4], (int)($m[5] ?? 0), strtolower($m[6] ?? '')];
    $clock = function (int $hour, string $meridiem): int {
        if ($meridiem === 'a') { return $hour % 12; }
        if ($meridiem === 'p') { return $hour % 12 + 12; }
        return ($hour >= 1 && $hour < 7) ? $hour + 12 : $hour;   // no AM/PM: 1–6 o'clock is an afternoon class
    };
    if ($p1 === '' && $p2 !== '') {
        // "1-4pm" shares the meridiem; "11-1pm" starts in the morning.
        $p1 = ($h1 % 12 > $h2 % 12 && $p2 === 'p') ? 'a' : $p2;
    }
    $start = $clock($h1, $p1) * 60 + $m1;
    $end = $clock($h2, $p2 === '' ? $p1 : $p2) * 60 + $m2;
    if ($m1 > 59 || $m2 > 59 || $end <= $start || $end > 24 * 60) { return null; }
    return [$start, $end];
}

function format_minutes(int $minutes): string {
    return (new DateTimeImmutable('today'))->setTime(intdiv($minutes, 60), $minutes % 60)->format('g:i A');
}

// Place each subject on the week. Returns [meetings, unplaced subjects, conflicts].
function faculty_week(array $subjects): array {
    $meetings = $unplaced = $conflicts = [];
    foreach ($subjects as $subject) {
        $days = parse_meeting_days($subject['day']);
        $time = parse_meeting_time($subject['time']);
        if (!$days || !$time) { $unplaced[] = $subject; continue; }
        foreach ($days as $day) {
            $meetings[] = ['subject' => $subject, 'day' => $day, 'start' => $time[0], 'end' => $time[1], 'conflict' => false];
        }
    }
    usort($meetings, fn($a, $b) => [$a['day'], $a['start']] <=> [$b['day'], $b['start']]);
    foreach ($meetings as $i => $a) {
        foreach (array_slice($meetings, $i + 1, null, true) as $j => $b) {
            if ($a['day'] === $b['day'] && $b['start'] < $a['end'] && $a['subject']['ID'] !== $b['subject']['ID']) {
                $meetings[$i]['conflict'] = $meetings[$j]['conflict'] = true;
                $conflicts[] = [$a, $b];
            }
        }
    }
    return [$meetings, $unplaced, $conflicts];
}

function conflict_sentence(array $pair): string {
    [$a, $b] = $pair;
    return sprintf('%s and %s overlap on %s (%s–%s and %s–%s).', $a['subject']['subjectcode'], $b['subject']['subjectcode'], WEEKDAYS[$a['day']],
        format_minutes($a['start']), format_minutes($a['end']), format_minutes($b['start']), format_minutes($b['end']));
}

function faculty_name(mysqli $conn, int $facultyID): string {
    $stmt = $conn->prepare('SELECT fullname FROM usertbl WHERE ID = ?');
    $stmt->bind_param('i', $facultyID);
    $stmt->execute();
    return (string)($stmt->get_result()->fetch_column() ?? '');
}

// Semester chosen in ?sem=, falling back to the featured one.
function faculty_requested_term(array $windows): string {
    $requested = $_GET['sem'] ?? '';
    return in_array($requested, SEMESTERS, true) ? $requested : faculty_featured_term($windows);
}
