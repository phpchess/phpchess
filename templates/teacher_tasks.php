<?php

/*******************************************************
 * A TEACHER'S OR CLUB ADMIN'S OWN TASKS AND REMINDERS *
 *******************************************************/

/**
 * A teacher's or club admin's own tasks and reminders.
 * The admin menu across the top comes later; the full teacher
 * work list.
 *
 * Variables: $tasks (list of task arrays), $reminders (list of Reminder),
 * $summaryOff (bool), $basePath, $csrfToken, $t.
 *
 * Shown by ContactAdminController.
 */
?>

<?php if ($reminders !== []) : ?>
    <section aria-labelledby="teacher-reminders">
        <h2 id="teacher-reminders"><?= e($t->text('worklist.area.reminders')) ?></h2>
        <ul class="text-list">
            <?php foreach ($reminders as $reminder) : ?>
                <li><a href="<?= e($basePath . $reminder->link) ?>"><?= e($t->text($reminder->languageKey, $reminder->values)) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section aria-labelledby="teacher-tasks">
    <h2 id="teacher-tasks"><?= e($t->text('tasks.list_title')) ?></h2>
    <?php if ($tasks === []) : ?>
        <p><?= e($t->text('tasks.none')) ?></p>
    <?php else : ?>
        <ul class="text-list">
            <?php foreach ($tasks as $task) : ?>
                <li>
                    <strong><?= e($task['title']) ?></strong>
                    (<?= e($t->text('tasks.every', ['days' => $task['interval_days']])) ?>;
                    <?= e($t->text('tasks.due', ['date' => gmdate('Y-m-d', $task['due_at'])])) ?>)
                    <span class="button-row">
                        <form method="post" action="<?= e($basePath) ?>/tasks/<?= e($task['id']) ?>/done" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="icon-button" title="<?= e($t->text('tasks.done')) ?>" aria-label="<?= e($t->text('tasks.done')) ?>"><?= $template->render('partials/icon', ['icon' => 'check']) ?></button>
                        </form>
                        <form method="post" action="<?= e($basePath) ?>/tasks/<?= e($task['id']) ?>/delete" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="icon-button" title="<?= e($t->text('common.remove')) ?>" aria-label="<?= e($t->text('common.remove')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'trash']) ?></button>
                        </form>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section aria-labelledby="teacher-new-task">
    <h2 id="teacher-new-task"><?= e($t->text('tasks.new_title')) ?></h2>
    <form method="post" action="<?= e($basePath) ?>/tasks" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <label><?= e($t->text('tasks.name')) ?>
            <input type="text" name="title" maxlength="200" required>
        </label>
        <label><?= e($t->text('tasks.interval_days')) ?>
            <input type="number" name="interval_days" min="1" max="365" value="7" required>
        </label>
        <button class="icon-button" type="submit" title="<?= e($t->text('tasks.add')) ?>" aria-label="<?= e($t->text('tasks.add')) ?>"><?= $template->render('partials/icon', ['icon' => 'add']) ?></button>
    </form>
</section>

<section aria-labelledby="teacher-summary">
    <h2 id="teacher-summary"><?= e($t->text('reminders.summary_title')) ?></h2>
    <form method="post" action="<?= e($basePath) ?>/tasks/summary" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <label class="checkbox"><input type="checkbox" name="summary_off" value="1"<?= $summaryOff ? ' checked' : '' ?>> <?= e($t->text('reminders.summary_off_me')) ?></label>
        <button type="submit" class="icon-button" title="<?= e($t->text('common.save')) ?>" aria-label="<?= e($t->text('common.save')) ?>"><?= $template->render('partials/icon', ['icon' => 'save']) ?></button>
    </form>
</section>
