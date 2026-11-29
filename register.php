<?php
require_once __DIR__ . '/includes/auth.php';
$publicRegistration = true;
$registrationDestination = 'portal.php';
require __DIR__ . '/includes/student_registration.php';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create Student Account · Rizing University</title>
<link rel="icon" type="image/png" href="assets/img/crest-orange.png"><link rel="stylesheet" href="assets/css/workspace.css"><link rel="stylesheet" href="assets/css/feedback.css"><link rel="stylesheet" href="assets/css/motion.css"></head>
<body><header class="header"><div class="bar"><a class="brand" href="./"><img class="mark" src="assets/img/crest-white.png" width="48" height="48" alt="">Rizing University</a><span class="identity"><a href="portal.php">Portal Sign In</a></span></div></header>
<main class="registration"><h1>Create Student Account</h1>
<p>Complete your student profile to receive your student ID. Your initial password is your birthdate in YYYY-MM-DD format.</p>
<p>Please read the <a href="privacy.php" target="_blank" rel="noopener">Privacy Notice (opens in a new tab)</a> before submitting your information.</p>
<?php render_notices(); ?>
<form class="cmxform" method="post"><?php require __DIR__ . '/Admin/includes/student_form.php'; ?>
<button name="register">Create Student Account</button></form></main></body></html>
