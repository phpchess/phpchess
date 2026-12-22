<?php

/****************************
 * THE MEMBER'S PREFERENCES *
 ****************************/

/**
 * The member's preferences: language, light/dark, board, pieces, email notices.
 *
 * Variables: $preferences (Preferences), $languages (list of string),
 * $moveEmailModes (list of string, the admin's choices), $moveEmail (string),
 * $computerDelay (string, one of Preferences::COMPUTER_DELAYS),
 * $moveList (string, one of Preferences::MOVE_LISTS),
 * $reviewTutorPlace (string, one of Preferences::REVIEW_TUTOR_PLACES),
 * $moveSpeed (int, tenths of a second, 0 to 30),
 * $tutorChoice (int|null: the own tutor, 0 = the site's; null when players may not choose),
 * $basePath, $csrfToken, $t.
 *
 * Shown by PreferencesController.
 */

use PhpChess\Domain\Identity\Preferences;

?>

<form method="post" action="<?= e($basePath) ?>/account/preferences" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

    <label><?= e($t->text('preferences.language')) ?>
        <select name="language">
            <?php foreach ($languages as $language) : ?>
                <option value="<?= e($language) ?>"<?= $language === $preferences->language ? ' selected' : '' ?>><?= e($t->text('language.' . $language)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <fieldset>
        <legend><?= e($t->text('preferences.colour_scheme')) ?></legend>
        <?php foreach (Preferences::COLOUR_SCHEMES as $scheme) : ?>
            <label class="checkbox"><input type="radio" name="colour_scheme" value="<?= e($scheme) ?>"<?= $scheme === $preferences->colourScheme ? ' checked' : '' ?>> <?= e($t->text('preferences.colour_scheme.' . $scheme)) ?></label>
        <?php endforeach; ?>
    </fieldset>

    <label><?= e($t->text('preferences.board')) ?>
        <select name="board_theme">
            <?php foreach (Preferences::BOARD_THEMES as $board) : ?>
                <option value="<?= e($board) ?>"<?= $board === $preferences->boardTheme ? ' selected' : '' ?>><?= e($t->text('preferences.board.' . $board)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label><?= e($t->text('preferences.pieces')) ?>
        <select name="piece_set">
            <?php foreach (Preferences::PIECE_SETS as $pieces) : ?>
                <option value="<?= e($pieces) ?>"<?= $pieces === $preferences->pieceSet ? ' selected' : '' ?>><?= e($t->text('preferences.pieces.' . $pieces)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label class="checkbox"><input type="checkbox" name="email_notices" value="yes"<?= $preferences->emailNotices ? ' checked' : '' ?>> <?= e($t->text('preferences.email_notices')) ?></label>

    <label><?= e($t->text('preferences.move_email')) ?>
        <select name="move_email">
            <?php foreach ($moveEmailModes as $mode) : ?>
                <option value="<?= e($mode) ?>"<?= $mode === $moveEmail ? ' selected' : '' ?>><?= e($t->text('move_email.' . $mode)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label><?= e($t->text('preferences.computer_delay')) ?>
        <select name="computer_delay">
            <?php foreach (Preferences::COMPUTER_DELAYS as $delay) : ?>
                <option value="<?= e($delay) ?>"<?= $delay === $computerDelay ? ' selected' : '' ?>><?= e($t->text('computer_delay.' . $delay)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label><?= e($t->text('preferences.move_list')) ?>
        <select name="move_list">
            <?php foreach (Preferences::MOVE_LISTS as $choice) : ?>
                <option value="<?= e($choice) ?>"<?= $choice === $moveList ? ' selected' : '' ?>><?= e($t->text('move_list.' . $choice)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label><?= e($t->text('preferences.review_tutor')) ?>
        <select name="review_tutor">
            <?php foreach (Preferences::REVIEW_TUTOR_PLACES as $place) : ?>
                <option value="<?= e($place) ?>"<?= $place === $reviewTutorPlace ? ' selected' : '' ?>><?= e($t->text('review_tutor.' . $place)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <?php // One slider for every move that plays by itself; the number beside it follows the slider.?>
    <label><?= e($t->text('preferences.move_speed')) ?>
        <span class="speed-slider">
            <input type="range" name="move_speed" min="0" max="3" step="0.1" value="<?= e(number_format($moveSpeed / 10, 1, '.', '')) ?>">
            <output><?= e(number_format($moveSpeed / 10, 1, '.', '')) ?> s</output>
        </span>
    </label>
    <p class="muted"><?= e($t->text('preferences.move_speed_hint')) ?></p>

    <button class="icon-button" type="submit" title="<?= e($t->text('common.save')) ?>" aria-label="<?= e($t->text('common.save')) ?>"><?= $template->render('partials/icon', ['icon' => 'save']) ?></button>
</form>

<?php if ($tutorChoice !== null) : ?>
    <?php // The tutor who presents my reviews.?>
    <form method="post" action="<?= e($basePath) ?>/account/tutor" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <fieldset class="tutor-choice">
            <legend><?= e($t->text('tutor.own_choice')) ?></legend>
            <label class="tutor-option"><input type="radio" name="tutor" value="0"<?= $tutorChoice === 0 ? ' checked' : '' ?>> <?= e($t->text('tutor.site_default')) ?></label>
            <?php foreach ([1, 2, 3, 4] as $tutorNumber) : ?>
                <label class="tutor-option">
                    <input type="radio" name="tutor" value="<?= e($tutorNumber) ?>"<?= $tutorChoice === $tutorNumber ? ' checked' : '' ?>>
                    <img src="<?= e($basePath) ?>/assets/faces/computer/tutors/tutor<?= e($tutorNumber) ?>/03-medium-smile.jpg" alt="<?= e($t->text('tutor.name', ['number' => $tutorNumber])) ?>" width="64" height="64">
                </label>
            <?php endforeach; ?>
        </fieldset>
        <button type="submit" class="icon-button" title="<?= e($t->text('tutor.save')) ?>" aria-label="<?= e($t->text('tutor.save')) ?>"><?= $template->render('partials/icon', ['icon' => 'save']) ?></button>
    </form>
<?php endif; ?>

<div class="button-row account-pages">
    <a class="button button-secondary" href="<?= e($basePath) ?>/account/password"><?= $template->render('partials/icon', ['icon' => 'key']) ?> <?= e($t->text('password.title')) ?></a>
    <a class="button button-secondary" href="<?= e($basePath) ?>/account/vacation"><?= $template->render('partials/icon', ['icon' => 'away']) ?> <?= e($t->text('vacation.title')) ?></a>
    <a class="button button-secondary" href="<?= e($basePath) ?>/account/profile"><?= $template->render('partials/icon', ['icon' => 'edit']) ?> <?= e($t->text('profile.edit_title')) ?></a>
    <a class="button button-secondary" href="<?= e($basePath) ?>/account/notifications"><?= $template->render('partials/icon', ['icon' => 'bell']) ?> <?= e($t->text('notifications.title')) ?></a>
    <a class="button button-secondary" href="<?= e($basePath) ?>/account/devices"><?= $template->render('partials/icon', ['icon' => 'device']) ?> <?= e($t->text('devices.title')) ?></a>
    <a class="button button-secondary" href="<?= e($basePath) ?>/account/data"><?= $template->render('partials/icon', ['icon' => 'me']) ?> <?= e($t->text('own_data.title')) ?></a>
    <a class="button button-secondary" href="<?= e($basePath) ?>/archived-games"><?= $template->render('partials/icon', ['icon' => 'archive']) ?> <?= e($t->text('archived_games.title')) ?></a>
    <a class="button button-secondary" href="<?= e($basePath) ?>/contact-admin"><?= $template->render('partials/icon', ['icon' => 'mail']) ?> <?= e($t->text('contact_admin.title')) ?></a>
</div>
<script type="module" src="<?= e($basePath) ?>/assets/js/account/speed-slider.js"></script>
