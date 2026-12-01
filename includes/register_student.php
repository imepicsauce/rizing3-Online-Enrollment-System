<?php
require_once __DIR__ . '/../Admin/includes/student_form_lib.php';

require_once __DIR__ . '/enrollment_access_schema.php';

function ensure_student_id_sequence(mysqli $conn): void {
    try {
        $conn->query('SELECT last_issued FROM student_id_sequence LIMIT 0');
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() !== 1146) {
            throw $error;
        }
        // This additive migration is safe if two first registrations arrive together.
        // MySQL commits DDL implicitly, so run it before the account transaction.
        $conn->query(file_get_contents(__DIR__ . '/../database/migrations/2026-student-id-format.sql'));
    }
}

// The caller holds the transaction until both the account and student profile are saved.
function next_student_id(mysqli $conn): string {
    $year = (int)(new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y');
    $lock = $conn->prepare("INSERT INTO student_id_sequence (registration_year, last_issued)
        VALUES (?, 0) ON DUPLICATE KEY UPDATE last_issued=last_issued");
    $lock->bind_param('i', $year);
    $lock->execute();

    $read = $conn->prepare("SELECT last_issued FROM student_id_sequence WHERE registration_year=? FOR UPDATE");
    $read->bind_param('i', $year);
    $read->execute();
    $number = (int)$read->get_result()->fetch_row()[0];
    $used = $conn->prepare("SELECT EXISTS(SELECT 1 FROM studenttbl WHERE studnum=?)
        OR EXISTS(SELECT 1 FROM usertbl WHERE username=?)");
    $prefix = sprintf('%02d-', $year % 100);
    while ($number < 9999) {
        $studentID = $prefix . sprintf('%04d', ++$number);
        $used->bind_param('ss', $studentID, $studentID);
        $used->execute();
        if (!$used->get_result()->fetch_row()[0]) {
            $save = $conn->prepare("UPDATE student_id_sequence SET last_issued=? WHERE registration_year=?");
            $save->bind_param('ii', $number, $year);
            $save->execute();
            return $studentID;
        }
    }
    throw new OverflowException("All student IDs for this registration year have been issued. Please contact the registrar.");
}

// $claimable: the account has no password yet; the student sets one on the Create student account page.
// $within runs inside the transaction with the new student ID, before commit.
function register_student(mysqli $conn, array $v, bool $claimable = false, ?callable $within = null): string {
    $fullname = student_fullname($v);
    $passwordHash = $claimable ? '' : password_make($v['bdate']);
    $mustChange = $claimable ? 0 : 1;

    ensure_enrollment_access($conn);
    ensure_student_id_sequence($conn);
    $conn->begin_transaction();
    try {
        $studentID = next_student_id($conn);
        $account = $conn->prepare("INSERT INTO usertbl (username, password, fullname, user_type, must_change_password)
            VALUES (?, ?, ?, 'student', ?)");
        $account->bind_param("sssi", $studentID, $passwordHash, $fullname, $mustChange);
        $account->execute();
        $accountID = $conn->insert_id;

        $profile = $conn->prepare("INSERT INTO studenttbl
            (accountID, studnum, fname, minitial, lname, address, contact, emailaddress, birthdate, course, yearlvl, gender,
             fathername, mothername, guardianname, birthplace, civilstatus, elemschool, dategradelem, hsschool, datehsgrad,
             lastgrad, datelastgrad, addresslastgrad)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $profile->bind_param("isssssssssssssssssssssss", $accountID, $studentID, $v['fname'], $v['minitial'], $v['lname'],
            $v['address'], $v['cnumber'], $v['email'], $v['bdate'], $v['course'], $v['yrlvlsec'], $v['gender'],
            $v['fathername'], $v['mothername'], $v['guardianname'], $v['bplace'], $v['cstatus'], $v['elemschool'],
            $v['yrgradelem'], $v['hschool'], $v['yrgradhs'], $v['lastschool'], $v['yrlast'], $v['address2']);
        $profile->execute();
        if ($within) { $within($studentID); }
        $conn->commit();
        return $studentID;
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }
}
