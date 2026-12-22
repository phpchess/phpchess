<?php

/******************
 * THE ABOUT PAGE *
 ******************/

/**
 * The About page: which phpChess runs here, its licence, and the
 * people who wrote each language. Linked from the footer of every page.
 *
 * Variables: $version (string), $languages (list of array{name, credits}), $t, $template.
 *
 * Shown by ContentController.
 */
?>
<p><?= e($t->text('about.intro', ['version' => $version])) ?></p>

<h2><?= e($t->text('about.languages')) ?></h2>
<ul class="text-list">
    <?php foreach ($languages as $language) : ?>
        <li><strong><?= e($language['name']) ?></strong>: <?= e($language['credits']) ?></li>
    <?php endforeach; ?>
</ul>
