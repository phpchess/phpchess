<?php

/***********************
 * CREATE A TOURNAMENT *
 ***********************/

/**
 * Create a tournament: a name and three choices (format, pace,
 * who may join) make a working tournament; the rest has defaults behind
 * "More settings". Afterwards the organiser lands on the manage page.
 *
 * "Propose from dates" sends the form back here with round days and a
 * break filled in, the calendar they give and a short message; nothing is saved.
 *
 * Variables: $timeControls (list of string), $maximumDays (int), $values (the form's
 * values, [] for a new form), $calendarRounds (the proposed calendar, or []),
 * $proposalMessage (string), $basePath, $csrfToken, $t, $template.
 *
 * Shown by TournamentManageController.
 */
?>
<?php if ($proposalMessage !== '') : ?>
    <p class="notice-success" role="status"><?= e($proposalMessage) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/tournaments/new" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <?= $template->render('tournaments/settings_fields', [
        'values' => $values,
        'calendarRounds' => $calendarRounds,
        'timeControls' => $timeControls,
        'maximumDays' => $maximumDays,
        'lockFormat' => false,
        't' => $t,
        'template' => $template,
    ]) ?>
    <button type="submit" class="icon-button" title="<?= e($t->text('tournament.create_button')) ?>" aria-label="<?= e($t->text('tournament.create_button')) ?>"><?= $template->render('partials/icon', ['icon' => 'add']) ?></button>
</form>
