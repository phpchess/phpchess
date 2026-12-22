<?php

/**************************************************************
 * THE ERRORS, GROUPED BY MESSAGE, WITH WHAT TO DO ABOUT EACH *
 **************************************************************/

/**
 * The errors, grouped by message, with what to do about each.
 *
 * Each group shows how often and when it happened, where in the code, and
 * the advice in plain words. Two buttons:
 *   - "Mark handled": hidden until it happens again;
 *   - "Ignore this kind": never waits again, for errors the admin cannot
 *     change while the site works; "Show again" undoes it.
 *
 * Variables: $groups (list of arrays from ErrorGroupRepository::list() plus
 * advice_key), $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 *
 * Shown by AdminInboxController.
 */
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<p><?= e($t->text('errors.explain')) ?></p>

<?php if ($groups === []) : ?>
    <p><?= e($t->text('errors.none')) ?></p>
<?php endif; ?>

<?php foreach ($groups as $group) : ?>
    <article class="card<?= $group['is_waiting'] ? '' : ' muted' ?>">
        <h2><?= e($group['kind']) ?></h2>
        <p><code><?= e($group['message']) ?></code></p>
        <p class="hint"><?= e($t->text('errors.seen', [
            'times' => $group['times'],
            'first' => gmdate('Y-m-d H:i', $group['first_at']),
            'last' => gmdate('Y-m-d H:i', $group['last_at']),
            'place' => $group['place'],
        ])) ?></p>
        <p><strong><?= e($t->text('errors.what_to_do')) ?></strong> <?= e($t->text($group['advice_key'])) ?></p>

        <?php if ($group['is_ignored']) : ?>
            <p class="hint"><?= e($t->text('errors.is_ignored')) ?></p>
        <?php elseif (!$group['is_waiting']) : ?>
            <p class="hint"><?= e($t->text('errors.is_handled')) ?></p>
        <?php endif; ?>

        <div class="button-row">
            <?php if ($group['is_waiting']) : ?>
                <form method="post" action="<?= e($basePath) ?>/admin/errors/<?= e($group['id']) ?>/handled" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="icon-button" title="<?= e($t->text('errors.mark_handled')) ?>" aria-label="<?= e($t->text('errors.mark_handled')) ?>"><?= $template->render('partials/icon', ['icon' => 'check']) ?></button>
                </form>
            <?php endif; ?>
            <form method="post" action="<?= e($basePath) ?>/admin/errors/<?= e($group['id']) ?>/ignore" class="inline-form">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="ignore" value="<?= $group['is_ignored'] ? '0' : '1' ?>">
                <button type="submit" class="icon-button" title="<?= e($t->text($group['is_ignored'] ? 'errors.show_again' : 'errors.ignore')) ?>" aria-label="<?= e($t->text($group['is_ignored'] ? 'errors.show_again' : 'errors.ignore')) ?>"><?= $template->render('partials/icon', ['icon' => $group['is_ignored'] ? 'eye' : 'remove']) ?></button>
            </form>
        </div>
    </article>
<?php endforeach; ?>
