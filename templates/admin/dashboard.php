<?php

/************************
 * THE ADMIN START PAGE *
 ************************/

/**
 * The admin start page: the work list, area by area.
 *
 * Each area has a heading with the number of things waiting, then its
 * lines: what it is, a link to where it is done, and, when there is one,
 * what to do in plain words. Lines that only inform are grey.
 *
 * Variables: $workList (array of area => list of WorkItem, or null while
 * database updates wait), $pendingCount (int), $mayPlay (bool),
 * $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 *
 * Shown by DashboardController.
 */

use PhpChess\Domain\Admin\WorkItem;

?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>


<?php if ($workList === null) : ?>
    <?php // Before the database updates have run, only the old short page shows.?>
    <?php if ($pendingCount > 0) : ?>
        <p class="button-row"><a class="button button-secondary" href="<?= e($basePath) ?>/admin/users?state=pending"><?= $template->render('partials/icon', ['icon' => 'players']) ?> <?= e($t->text('admin.dashboard.pending', ['count' => $pendingCount])) ?></a></p>
    <?php else : ?>
        <p><?= e($t->text('admin.dashboard.nothing_waiting')) ?></p>
    <?php endif; ?>
<?php else : ?>
    <p><?= e($t->text('worklist.explain')) ?></p>

    <?php foreach ($workList as $area => $items) : ?>
        <?php
        // How many lines of this area wait for the admin.
        $waitingCount = count(array_filter($items, fn (WorkItem $item): bool => $item->isWaiting));
        ?>
        <section class="work-area" id="<?= e($area) ?>" aria-labelledby="area-<?= e($area) ?>">
            <h2 id="area-<?= e($area) ?>">
                <?= e($t->text('worklist.area.' . $area)) ?>
                <?php if ($waitingCount > 0) : ?>
                    <span class="badge"><?= e($waitingCount) ?></span>
                <?php endif; ?>
            </h2>
            <?php if ($items === []) : ?>
                <p class="muted"><?= e($t->text('worklist.nothing')) ?></p>
            <?php else : ?>
                <ul class="text-list work-items">
                    <?php foreach ($items as $item) : ?>
                        <?php
                        // A task's name is a language key, or the admin's own words after "=".
                        $values = $item->values;
                        if (isset($values['task']) && is_string($values['task'])) {
                            $values['task'] = str_starts_with($values['task'], '=') ? substr($values['task'], 1) : $t->text($values['task']);
                        }
                        ?>
                        <li class="<?= $item->isWaiting ? 'work-waiting' : 'muted' ?>">
                            <a href="<?= e($basePath . $item->link) ?>"><?= e($t->text($item->languageKey, $values)) ?></a>
                            <?php if ($item->adviceKey !== '') : ?>
                                <br><span class="hint"><?= e($t->text($item->adviceKey)) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($area === 'playing') : ?>
                <form method="post" action="<?= e($basePath) ?>/admin/playing" class="form">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                    <label class="checkbox"><input type="checkbox" name="may_play" value="1"<?= $mayPlay ? ' checked' : '' ?>> <?= e($t->text('worklist.playing.switch')) ?></label>
                    <p class="hint"><?= e($t->text('worklist.playing.explain')) ?></p>
                    <button type="submit" class="icon-button" title="<?= e($t->text('common.save')) ?>" aria-label="<?= e($t->text('common.save')) ?>"><?= $template->render('partials/icon', ['icon' => 'save']) ?></button>
                </form>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
