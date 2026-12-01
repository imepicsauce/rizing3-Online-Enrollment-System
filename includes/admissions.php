<?php
// Enrollment applications: apply -> registrar accepts (student ID issued) -> applicant creates the student account.
require_once __DIR__ . '/register_student.php';

const APPLICATION_STATUSES = ['pending' => 'Under review', 'accepted' => 'Accepted', 'declined' => 'Not accepted'];
const LOOKUP_MAX_FAILS = 5;   // wrong reference/birthdate pairs per 15 minutes from one address

// Create the applications table on installations that predate it (needs CREATE privilege).
function ensure_admissions(mysqli $conn): void {
    try {
        $conn->query('SELECT 1 FROM applications LIMIT 0');
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() !== 1146) { throw $error; }
        $conn->query(preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/../database/migrations/2026-admissions.sql')));
    }
}

function normalize_reference(string $reference): string {
    return strtoupper(preg_replace('/\s+/', '', $reference));
}

function new_application_reference(mysqli $conn): string {
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   // no 0/O or 1/I/L to misread
    $exists = $conn->prepare('SELECT 1 FROM applications WHERE reference=?');
    do {
        $code = 'APP-';
        for ($i = 0; $i < 8; $i++) { $code .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
        $exists->bind_param('s', $code);
        $exists->execute();
    } while ($exists->get_result()->num_rows);
    return $code;
}

// Returns the reference number, or throws DomainException with a message for the applicant.
function submit_application(mysqli $conn, array $v): string {
    ensure_admissions($conn);
    $same = $conn->prepare("SELECT status FROM applications WHERE fname=? AND lname=? AND birthdate=? AND status IN ('pending','accepted') LIMIT 1");
    $same->bind_param('sss', $v['fname'], $v['lname'], $v['bdate']);
    $same->execute();
    if ($row = $same->get_result()->fetch_assoc()) {
        throw new DomainException($row['status'] === 'pending'
            ? 'An application with this name and birthdate is already under review. Check its status with your reference number.'
            : 'An application with this name and birthdate was already accepted. Check its status with your reference number to get your student ID.');
    }
    $student = $conn->prepare('SELECT 1 FROM studenttbl WHERE fname=? AND lname=? AND birthdate=? LIMIT 1');
    $student->bind_param('sss', $v['fname'], $v['lname'], $v['bdate']);
    $student->execute();
    if ($student->get_result()->num_rows) {
        throw new DomainException('You are already enrolled as a student. Sign in to the portal with your student ID.');
    }
    $details = array_intersect_key($v, array_flip(STUDENT_FIELDS));
    unset($details['username'], $details['snum']);
    $json = json_encode($details, JSON_UNESCAPED_UNICODE);
    $reference = new_application_reference($conn);
    $insert = $conn->prepare('INSERT INTO applications (reference, fname, lname, birthdate, email, course, details) VALUES (?,?,?,?,?,?,?)');
    $insert->bind_param('sssssss', $reference, $v['fname'], $v['lname'], $v['bdate'], $v['email'], $v['course'], $json);
    $insert->execute();
    return $reference;
}

// The application matching a reference and birthdate, or null.
function find_application(mysqli $conn, string $reference, string $birthdate): ?array {
    ensure_admissions($conn);
    $reference = normalize_reference($reference);
    $stmt = $conn->prepare('SELECT a.*, c.course_title, u.password AS account_password FROM applications a
        LEFT JOIN courses_tbl c ON c.course_code=a.course
        LEFT JOIN studenttbl s ON s.studnum=a.studnum LEFT JOIN usertbl u ON u.ID=s.accountID
        WHERE a.reference=? AND a.birthdate=?');
    $stmt->bind_param('ss', $reference, $birthdate);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function application_account_ready(array $application): bool {
    return $application['status'] === 'accepted' && ($application['account_password'] ?? '') !== '';
}

// Accept: issue a student ID and an account without a password, in one transaction. Returns the student ID.
function accept_application(mysqli $conn, int $id, string $yearLevel): string {
    ensure_admissions($conn);
    $stmt = $conn->prepare("SELECT * FROM applications WHERE ID=? AND status='pending'");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $application = $stmt->get_result()->fetch_assoc();
    if (!$application) { throw new DomainException('That application was already decided.'); }
    $v = array_fill_keys(STUDENT_FIELDS, '');
    $v = array_merge($v, array_map('strval', (array)json_decode($application['details'], true)));
    $v['yrlvlsec'] = $yearLevel;
    return register_student($conn, $v, true, function (string $studentID) use ($conn, $id) {
        $mark = $conn->prepare("UPDATE applications SET status='accepted', studnum=?, decided_at=NOW() WHERE ID=? AND status='pending'");
        $mark->bind_param('si', $studentID, $id);
        $mark->execute();
        if ($mark->affected_rows !== 1) { throw new DomainException('That application was already decided.'); }
    });
}

function decline_application(mysqli $conn, int $id, string $note): bool {
    $stmt = $conn->prepare("UPDATE applications SET status='declined', decision_note=?, decided_at=NOW() WHERE ID=? AND status='pending'");
    $stmt->bind_param('si', $note, $id);
    $stmt->execute();
    return $stmt->affected_rows === 1;
}

// Set the first password on an accepted applicant's account. Returns '' on success or an error message.
function claim_student_account(mysqli $conn, string $studentID, string $reference, string $birthdate, string $password): string {
    $application = find_application($conn, $reference, $birthdate);
    if (!$application || $application['status'] !== 'accepted' || $application['studnum'] !== $studentID) {
        return 'We couldn’t match that student ID, reference number and birthdate to an accepted application.';
    }
    if (application_account_ready($application)) {
        return 'This student account has already been created. Sign in to the portal instead.';
    }
    $hash = password_make($password);
    $stmt = $conn->prepare("UPDATE usertbl u JOIN studenttbl s ON s.accountID=u.ID SET u.password=?, u.must_change_password=0 WHERE s.studnum=? AND u.password=''");
    $stmt->bind_param('ss', $hash, $studentID);
    $stmt->execute();
    return $stmt->affected_rows === 1 ? '' : 'This student account has already been created. Sign in to the portal instead.';
}

// Throttle public lookups with the sign-in attempt log.
function lookup_blocked(mysqli $conn, string $key): bool {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $stmt = $conn->prepare('SELECT COUNT(*) FROM login_attempts WHERE username=? AND ip=? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)');
    $stmt->bind_param('ss', $key, $ip);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_row()[0] >= LOOKUP_MAX_FAILS;
}

function lookup_failed(mysqli $conn, string $key): void {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $stmt = $conn->prepare('INSERT INTO login_attempts (username, ip) VALUES (?, ?)');
    $stmt->bind_param('ss', $key, $ip);
    $stmt->execute();
}
