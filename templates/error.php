<?php

/************************************************
 * A PLAIN ERROR PAGE FOR REFUSALS AND FAILURES *
 ************************************************/

/**
 * A plain error page for refusals and failures (404, 405, 419, 500).
 *
 * Variables: $status (int), $message (string, already in words), $basePath (string),
 * $t (the Translator: English, lang/en.php error.*).
 *
 * Shown in many places, among them Skin, ApiError and PageRenderer.
 */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($t->text('error.page_title', ['status' => $status])) ?></title>
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/base.css">
</head>
<body>
<main class="page">
    <h1><?= e($t->text('error.title', ['status' => $status])) ?></h1>
    <p><?= e($message) ?></p>
    <p class="button-row"><a class="button button-secondary" href="<?= e($basePath) ?>/"><?= e($t->text('error.back')) ?></a></p>
</main>
</body>
</html>
