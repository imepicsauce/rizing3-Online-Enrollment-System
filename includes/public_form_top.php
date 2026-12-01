<?php
// Header for the public admissions pages (apply, status, create account). Expects $pageTitle and $pageIntro.
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle) ?> · Rizing University</title>
<link rel="icon" type="image/png" href="assets/img/crest-orange.png"><link rel="stylesheet" href="<?= asset_v('assets/css/workspace.css') ?>"><link rel="stylesheet" href="<?= asset_v('assets/css/feedback.css') ?>"><link rel="stylesheet" href="<?= asset_v('assets/css/motion.css') ?>"></head>
<body><a class="skip" href="#main">Skip to content</a>
<header class="header"><div class="bar"><a class="brand" href="./"><img class="mark" src="assets/img/crest-white.png" width="48" height="48" alt="">Rizing University</a>
<nav class="identity" aria-label="Admissions"><a href="apply.php">Apply</a><a href="status.php">Application Status</a><a href="portal.php">Portal Sign In</a></nav></div></header>
<main class="registration" id="main">
<header class="print-mast"><img src="assets/img/crest-orange.png" width="44" height="44" alt=""> Rizing University</header>
<ol class="admission-steps" aria-label="How admission works">
<?php foreach (['apply.php' => 'Apply for enrollment', 'status.php' => 'Wait for acceptance', 'register.php' => 'Create your student account'] as $url => $label) { ?>
<li<?= basename($_SERVER['SCRIPT_NAME']) === $url ? ' aria-current="step"' : '' ?>><?= h($label) ?></li><?php } ?>
</ol>
<h1><?= h($pageTitle) ?></h1>
<p><?= $pageIntro ?></p>
<?php render_notices(); ?>
