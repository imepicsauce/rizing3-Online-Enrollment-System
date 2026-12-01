<?php
require_once __DIR__ . '/includes/auth.php';
$publicRegistration = true;
$registrationDestination = 'status.php';
require __DIR__ . '/includes/student_registration.php';
$pageTitle = 'Apply for enrollment';
$pageIntro = 'Fill in your details and submit your application. The registrar reviews every application. Once you are accepted you receive a student ID and can create your student account. Keep the reference number you get after submitting.';
require __DIR__ . '/includes/public_form_top.php';
?>
<form class="cmxform" method="post"><?php require __DIR__ . '/Admin/includes/student_form.php'; ?>
<button name="register">Submit application</button></form>
<p class="account-help">Already applied? <a href="status.php">Check your application status</a>.</p>
</main></body></html>
