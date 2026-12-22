<?php

/***********************************************
 * A SHORT MESSAGE PAGE INSIDE THE SITE LAYOUT *
 ***********************************************/

/**
 * A short message page inside the site layout, for example "This game does not exist" (404).
 *
 * Variables: $title (string), $message (string), $basePath, $t.
 *
 * Shown by ContentController, MemberPages and PlayPages.
 */
?>
<p><?= e($message) ?></p>
<p class="button-row"><a class="button button-secondary" href="<?= e($basePath) ?>/play"><?= $template->render('partials/icon', ['icon' => 'play']) ?> <?= e($t->text('play.back_to_games')) ?></a></p>
