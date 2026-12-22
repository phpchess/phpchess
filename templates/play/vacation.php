<?php

/************
 * VACATION *
 ************/

/**
 * Vacation: whole days off that pause the clocks of all my
 * correspondence games.
 *
 * Variables: $upcomingDays (list of "YYYY-MM-DD"), $daysLeft (int),
 * $daysPerYear (int), $today (string), $basePath, $csrfToken, $t.
 *
 * Shown by VacationController.
 */
?>
<p><?= e($t->text('vacation.explain', ['days' => $daysPerYear])) ?></p>
<p><strong><?= e($t->text('vacation.days_left', ['days' => $daysLeft])) ?></strong></p>

<?php if ($upcomingDays !== []) : ?>
    <h2><?= e($t->text('vacation.planned')) ?></h2>
    <p><?= e(implode(', ', $upcomingDays)) ?></p>
    <form method="post" action="<?= e($basePath) ?>/account/vacation/cancel" class="inline-form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <button type="submit" class="icon-button" title="<?= e($t->text('vacation.cancel')) ?>" aria-label="<?= e($t->text('vacation.cancel')) ?>"><?= $template->render('partials/icon', ['icon' => 'close']) ?></button>
    </form>
<?php endif; ?>

<h2><?= e($t->text('vacation.take')) ?></h2>
<form method="post" action="<?= e($basePath) ?>/account/vacation" class="form">
    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
    <label><?= e($t->text('vacation.first_day')) ?>
        <input type="date" name="first_day" min="<?= e($today) ?>" value="<?= e($today) ?>" required>
    </label>
    <label><?= e($t->text('vacation.number_of_days')) ?>
        <input type="number" name="days" min="1" max="<?= e(max(1, $daysLeft)) ?>" value="1" required>
    </label>
    <button class="icon-button" type="submit" title="<?= e($t->text('common.save')) ?>" aria-label="<?= e($t->text('common.save')) ?>"><?= $template->render('partials/icon', ['icon' => 'save']) ?></button>
</form>
