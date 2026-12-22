<?php

/*******************************
 * ONE BUTTON OF THE MAIN MENU *
 *******************************/

/**
 * One button of the main menu: an icon, its name and an optional number
 * badge (games waiting, unread messages).
 *
 * Variables: $href (string, full address), $label (string), $icon (string, a name
 * from partials/icon.php), $isCurrent (bool), $badge (int, 0 for none),
 * $t (Translator), $template (Template).
 *
 * Shown by templates/layout.php.
 */
?>
<li>
    <?php // The title is the hover text when the menu is folded to icons.?>
    <a href="<?= e($href) ?>" title="<?= e($label) ?>"<?= $isCurrent ? ' aria-current="page"' : '' ?>>
        <?= $template->render('partials/icon', ['icon' => $icon]) ?>
        <span class="nav-label"><?= e($label) ?></span>
        <?php if ($badge > 0) : ?>
            <span class="nav-badge" aria-label="<?= e($t->text('layout.waiting', ['count' => $badge])) ?>"><?= e($badge) ?></span>
        <?php endif; ?>
    </a>
</li>
