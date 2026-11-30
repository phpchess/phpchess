<?php
/**
 * Recurring tasks and the reminder panel (A167, A171, A175, A176).
 *
 *   1. the tasks, soonest due first, each with "Done" (due again after its
 *      interval) and, for own tasks, "Remove";
 *   2. a form to add an own task;
 *   3. the reminder panel: each reminder on or off, the backup reminder's
 *      days, and the summary email for things waiting too long.
 *
 * Variables: $tasks (list of task arrays plus title_key), $switchStates
 * (array of name => bool), $summaryOn (bool), $summaryDays (int),
 * $backupRemindDays (int), $warnings, $currentAdminPath, $basePath,
 * $csrfToken, $t, $template.
 */
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<h1><?= e($t->text('admin.tasks.title')) ?></h1>

<section aria-labelledby="tasks-title">
    <h2 id="tasks-title">1. <?= e($t->text('tasks.list_title')) ?></h2>
    <?php if ($tasks === []) : ?>
        <p><?= e($t->text('tasks.none')) ?></p>
    <?php else : ?>
        <ul class="text-list">
            <?php foreach ($tasks as $task) : ?>
                <?php $title = str_starts_with($task['title_key'], '=') ? substr($task['title_key'], 1) : $t->text($task['title_key']); ?>
                <li>
                    <strong><?= e($title) ?></strong>
                    (<?= e($t->text('tasks.every', ['days' => $task['interval_days']])) ?>;
                    <?= e($t->text('tasks.due', ['date' => gmdate('Y-m-d', $task['due_at'])])) ?><?php if ($task['role'] === 'teacher') : ?>, <?= e($t->text('tasks.teacher_task')) ?><?php endif; ?>)
                    <span class="button-row">
                        <form method="post" action="<?= e($basePath) ?>/admin/tasks/<?= e($task['id']) ?>/done" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="button button-secondary"><?= e($t->text('tasks.done')) ?></button>
                        </form>
                        <?php if ($task['code'] === '') : ?>
                            <form method="post" action="<?= e($basePath) ?>/admin/tasks/<?= e($task['id']) ?>/delete" class="inline-form">
                                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                                <button type="submit" class="button button-secondary"><?= e($t->text('tasks.delete')) ?></button>
                            </form>
                        <?php endif; ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section aria-labelledby="new-task-title">
    <h2 id="new-task-title">2. <?= e($t->text('tasks.new_title')) ?></h2>
    <form method="post" action="<?= e($basePath) ?>/admin/tasks" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <label><?= e($t->text('tasks.name')) ?>
            <input type="text" name="title" maxlength="200" required>
        </label>
        <label><?= e($t->text('tasks.interval_days')) ?>
            <input type="number" name="interval_days" min="1" max="365" value="7" required>
        </label>
        <button type="submit" class="button"><?= e($t->text('tasks.add')) ?></button>
    </form>
</section>

<section aria-labelledby="reminders-title">
    <h2 id="reminders-title">3. <?= e($t->text('reminders.panel_title')) ?></h2>
    <form method="post" action="<?= e($basePath) ?>/admin/reminders" class="form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <?php foreach ($switchStates as $name => $isOn) : ?>
            <label class="checkbox"><input type="checkbox" name="reminder_<?= e($name) ?>" value="1"<?= $isOn ? ' checked' : '' ?>> <?= e($t->text('reminders.switch.' . $name)) ?></label>
        <?php endforeach; ?>
        <label><?= e($t->text('reminders.backup_days')) ?>
            <input type="number" name="backup_remind_days" min="1" max="365" value="<?= e($backupRemindDays) ?>" required>
        </label>
        <label class="checkbox"><input type="checkbox" name="summary_on" value="1"<?= $summaryOn ? ' checked' : '' ?>> <?= e($t->text('reminders.summary_on')) ?></label>
        <label><?= e($t->text('reminders.summary_days')) ?>
            <input type="number" name="summary_days" min="1" max="365" value="<?= e($summaryDays) ?>" required>
        </label>
        <button type="submit" class="button"><?= e($t->text('worklist.save')) ?></button>
    </form>
</section>
