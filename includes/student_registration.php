<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/admissions.php';

$courses = array_column($conn->query("SELECT course_code FROM courses_tbl WHERE is_offered=1 ORDER BY course_code")->fetch_all(MYSQLI_ASSOC), 'course_code');
$v = [];
$isEdit = false;

if (isset($_POST['register'])) {
    foreach (STUDENT_FIELDS as $key) {
        $value = $_POST[$key] ?? '';
        $v[$key] = is_string($value) ? trim($value) : '';
    }
    if (!empty($publicRegistration) && $v['yrlvlsec'] === '') {
        $v['yrlvlsec'] = 'Pending assignment';
    }
    if (!csrf_valid()) {
        notify_user('Your session expired. Please try again.');
    } elseif ($v['bdate'] === '') {
        notify_user(empty($publicRegistration) ? 'Enter a birthdate to set the initial password.' : 'Enter your birthdate.');
    } elseif (!in_array($v['course'], $courses, true)) {
        notify_user('Please select a valid course.');
    } elseif (($err = student_validate($v)) !== '') {
        notify_user($err);
    } else {
        try {
            if (!empty($publicRegistration)) {
                // Applicants get a reference number, not an account. The registrar issues the student ID.
                $_SESSION['application_reference'] = submit_application($conn, $v);
                unset($_SESSION['csrf']);
                redirect_to($registrationDestination);
            }
            $studentID = register_student($conn, $v);
            notify_user("Student ID: $studentID. The initial password is the birthdate in YYYY-MM-DD format.", true);
            redirect_to($registrationDestination);
        } catch (DomainException $error) {
            notify_user($error->getMessage());
        } catch (OverflowException $error) {
            notify_user($error->getMessage());
        } catch (mysqli_sql_exception $error) {
            $code = $error->getCode();
            // Log the location and error number. Database messages can contain student details.
            $detail = '';
            if ($code === 1054 && preg_match("/Unknown column '([a-zA-Z0-9_.]+)'/", $error->getMessage(), $match)) {
                $detail = ' missing column ' . $match[1];
            }
            error_log(sprintf((empty($publicRegistration) ? 'Student registration' : 'Enrollment application') . ' failed (MySQL %d%s at %s line %d)', $code, $detail, basename($error->getFile()), $error->getLine()));
            if (in_array($code, [1054, 1146, 1142], true)) {
                $message = empty($publicRegistration)
                    ? 'Registration is unavailable. Ask the database administrator to check the enrollment migrations and database permissions.'
                    : 'Applications are temporarily unavailable. Please contact the registrar.';
            } else {
                $message = empty($publicRegistration) ? 'We could not save the account. Please try again.' : 'We could not save your application. Please try again or contact the registrar.';
            }
            notify_user($message . ' Reference: REG-' . $code . '.');
        }
    }
}
