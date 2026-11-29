<?php
require_once __DIR__ . '/includes/auth.php';
$school = require __DIR__ . '/config/school.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Privacy notice - Rizing University</title>
<link rel="icon" type="image/png" href="assets/img/crest-orange.png">
<link rel="stylesheet" href="assets/css/public.css">
<link rel="stylesheet" href="assets/css/motion.css">
</head>
<body class="home privacy-page">
<a class="skip" href="#privacy-content">Skip to content</a>
<header class="mast"><div class="wrap">
<a class="brand" href="./"><img class="mark" src="assets/img/crest-white.png" width="48" height="48" alt=""><span>Rizing University</span></a>
<nav aria-label="Main navigation"><a href="./#programs">Academics</a><a href="./#university">The university</a><a href="./#enrollment">Enrollment guide</a><a class="portal-link" href="portal.php">Portal sign in</a></nav>
</div></header>
<main id="privacy-content" class="wrap privacy-content">
<p class="section-kicker">Rizing University</p>
<h1>Privacy notice</h1>
<p>This online enrollment system collects the information you enter in your account and enrollment forms, including contact and personal details, so the university can identify students, review enrollment requests, maintain academic records, and contact students about their enrollment.</p>
<p>Only provide information requested by the form. Information submitted through the system may be viewed by authorized school personnel who manage student records and enrollment. Please keep your login credentials private and log out when you finish using a shared device.</p>
<p>For questions about access to your information, corrections, or how long records are kept, contact the Registrar's Office using the official details below.</p>
<h2>Registrar contact</h2>
<p><?= h($school['address']) ?></p>
<p>Official Registrar contact details have not yet been published. Please contact the school office directly.</p>
<a class="button" href="./">Return to university home</a>
</main>
<footer><div class="wrap"><span>Rizing University</span><span><?= h($school['address']) ?></span><a href="privacy.php">Privacy notice</a><a href="portal.php">Student &amp; staff portal</a></div></footer>
</body></html>
