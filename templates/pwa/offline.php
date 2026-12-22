<?php

/********************
 * THE OFFLINE PAGE *
 ********************/

/**
 * The offline page: shown by the service worker when there is no
 * connection and the page asked for was never opened on this device.
 *
 * Variables: $basePath, $t.
 *
 * Shown by AppController.
 */
?>
<p><?= e($t->text('offline.explain')) ?></p>
<p class="button-row">
    <a class="button" href="<?= e($basePath) ?>/"><?= $template->render('partials/icon', ['icon' => 'back']) ?> <?= e($t->text('offline.start_page')) ?></a>
    <a class="button button-secondary" href="<?= e($basePath) ?>/games"><?= $template->render('partials/icon', ['icon' => 'games']) ?> <?= e($t->text('games.title')) ?></a>
</p>
