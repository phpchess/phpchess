<?php

/******************************
 * THE INSTALLER'S PAGE FRAME *
 ******************************/

/**
 * The installer's page frame: header, step counter, content.
 *
 * Variables: $title (string), $stepNumber (int, 0 = no step shown),
 * $basePath (string), $contentHtml (string, HTML already rendered and escaped).
 * Texts come from lang/en.php (install.*) through $t, the Translator.
 *
 * Shown by InstallerController.
 */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($t->text('install.page_title', ['title' => $title])) ?></title>
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/base.css">
    <?php /* The pressed button shows a spinner while the next step works (busy-buttons.js). */ ?>
    <script type="module" src="<?= e($basePath) ?>/assets/js/busy-buttons.js"></script>
</head>
<body>
<main class="page">
    <header class="page-header">
        <p class="brand"><?= e($t->text('install.brand')) ?></p>
        <?php if ($stepNumber > 0) : ?>
            <p class="step-counter"><?= e($t->text('install.step_counter', ['step' => $stepNumber])) ?></p>
        <?php endif; ?>
    </header>
    <h1><?= e($title) ?></h1>
    <?= $contentHtml ?>
</main>
</body>
</html>
