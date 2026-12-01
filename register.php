<?php
// Accepted applicants create their student account here. Nobody can create one before the registrar accepts them.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/admissions.php';

const CLAIM_LOOKUP_KEY = 'create-account';
$v = ['id' => trim((string)($_GET['id'] ?? '')), 'reference' => '', 'bdate' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($v) as $key) { $v[$key] = trim((string)($_POST[$key] ?? '')); }
    $password = (string)($_POST['password'] ?? '');
    if (!csrf_valid()) {
        notify_user('Your session expired. Please try again.');
    } elseif (lookup_blocked($conn, CLAIM_LOOKUP_KEY)) {
        notify_user('Too many attempts. Please wait 15 minutes and try again.');
    } elseif (strlen($password) < 10) {
        notify_user('Choose a password with at least 10 characters.');
    } elseif ($password !== (string)($_POST['password2'] ?? '')) {
        notify_user('The passwords do not match.');
    } elseif (($error = claim_student_account($conn, $v['id'], $v['reference'], $v['bdate'], $password)) !== '') {
        lookup_failed($conn, CLAIM_LOOKUP_KEY);
        notify_user($error);
    } else {
        $_SESSION['new_student_id'] = $v['id'];
        unset($_SESSION['csrf'], $_SESSION['viewing_application']);
        notify_user('Your student account is ready. Sign in with your student ID and new password.', true);
        redirect_to('portal.php');
    }
}

$pageTitle = 'Create your student account';
$pageIntro = 'Only accepted applicants can create an account. Use the student ID shown on your <a href="status.php">application status</a> page, your reference number and your birthdate.';
require __DIR__ . '/includes/public_form_top.php';
?>
<form class="stack" method="post"><?= csrf_field() ?>
<label for="id">Student ID</label>
<input id="id" name="id" required maxlength="20" placeholder="26-0001" autocomplete="username" spellcheck="false" value="<?= h($v['id']) ?>">
<label for="reference">Application reference number</label>
<input id="reference" name="reference" required maxlength="20" placeholder="APP-XXXXXXXX" autocapitalize="characters" spellcheck="false" value="<?= h($v['reference']) ?>">
<label for="bdate">Birthdate</label>
<input id="bdate" name="bdate" type="date" required value="<?= h($v['bdate']) ?>">
<label for="password">Password (at least 10 characters)</label>
<input id="password" name="password" type="password" minlength="10" required autocomplete="new-password">
<label for="password2">Confirm password</label>
<input id="password2" name="password2" type="password" minlength="10" required autocomplete="new-password">
<div class="actions"><button name="create">Create student account</button></div>
</form>
<p class="account-help">Haven’t applied yet? <a href="apply.php">Apply for enrollment</a> first.</p>
</main></body></html>
