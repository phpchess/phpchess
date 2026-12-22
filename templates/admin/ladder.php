<?php

/**************************************
 * THE ADMIN'S LADDER PAGE (TEMPLATE) *
 **************************************/

/**
 * The admin's ladder page: one chapter at a time.
 *
 * Steps on the page, in order:
 *   1. choose the chapter (1-20);
 *   2. lessons: paste a PGN into a slot (the first game is used; it goes
 *      through the study scanner and the word filter), or empty a slot;
 *   3. puzzles: pick them all again from the bundled set, add an own one
 *      (position as FEN, moves in UCI, the first being the opponent's),
 *      or remove one.
 *
 * Variables: $chapter (int), $puzzles (list of array{position: int, rating: int, themes: list<string>, source: string, fen: string}),
 * $lessons (array<int, array{id: int, title: string}|null>: slot => board), $trainers (array<int, string>: slot => piece), $pieces (list of string), $puzzleBand (array{0: int, 1: int}), $puzzleThemes (list of string),
 * $warnings, $currentAdminPath, $basePath, $csrfToken, $t, $template.
 *
 * Shown by LadderAdminController.
 */

use PhpChess\Domain\Ladder\Ladder;

$chapterPath = $basePath . '/admin/ladder/' . $chapter;
?>
<?= $template->render('admin/header', ['warnings' => $warnings, 'currentAdminPath' => $currentAdminPath, 'basePath' => $basePath, 't' => $t, 'csrfToken' => $csrfToken]) ?>

<p class="muted"><?= e($t->text('admin.ladder.intro')) ?></p>

<?php // ===== 1. The chapter ===== ?>
<form method="get" action="<?= e($basePath) ?>/admin/ladder" class="inline-form">
    <label for="ladder-chapter"><?= e($t->text('admin.ladder.chapter')) ?></label>
    <select id="ladder-chapter" name="chapter">
        <?php for ($number = 1; $number <= Ladder::CHAPTERS; $number++) : ?>
            <option value="<?= e((string) $number) ?>"<?= $number === $chapter ? ' selected' : '' ?>>
                <?= e($t->text('ladder.chapter_name', ['chapter' => $number, 'from' => Ladder::bottomOf($number), 'to' => Ladder::topOf($number)])) ?>
            </option>
        <?php endfor; ?>
    </select>
    <button type="submit" class="icon-button" title="<?= e($t->text('admin.ladder.show')) ?>" aria-label="<?= e($t->text('admin.ladder.show')) ?>"><?= $template->render('partials/icon', ['icon' => 'eye']) ?></button>
</form>

<?php // ===== 2. Lessons ===== ?>
<section>
    <h2><?= e($t->text('ladder.kind.lesson')) ?></h2>
    <table>
        <?php for ($slot = 1; $slot <= Ladder::LESSONS_PER_CHAPTER; $slot++) : ?>
            <?php $board = $lessons[$slot] ?? null; ?>
            <tr>
                <td><?= e((string) $slot) ?></td>
                <td>
                    <?php if (isset($trainers[$slot])) : ?>
                        <?= e($t->text('ladder.trainer.title', ['piece' => $t->text('ladder.piece.' . $trainers[$slot])])) ?>
                        <form method="post" action="<?= e($chapterPath) ?>/lessons/<?= e((string) $slot) ?>/remove" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="icon-button" title="<?= e($t->text('common.remove')) ?>" aria-label="<?= e($t->text('common.remove')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'remove']) ?></button>
                        </form>
                    <?php elseif ($board !== null) : ?>
                        <a href="<?= e($basePath) ?>/learn/boards/<?= e((string) $board['id']) ?>"><?= e($board['title']) ?></a>
                        <form method="post" action="<?= e($chapterPath) ?>/lessons/<?= e((string) $slot) ?>/remove" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="icon-button" title="<?= e($t->text('common.remove')) ?>" aria-label="<?= e($t->text('common.remove')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'remove']) ?></button>
                        </form>
                    <?php else : ?>
                        <span class="muted"><?= e($t->text('ladder.coming_soon')) ?></span>
                    <?php endif; ?>
                    <details>
                        <summary><?= e($t->text('admin.ladder.set_lesson')) ?></summary>
                        <form method="post" action="<?= e($chapterPath) ?>/lessons/<?= e((string) $slot) ?>">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <textarea name="pgn" rows="6" required></textarea>
                            <button type="submit" class="icon-button" title="<?= e($t->text('admin.ladder.save_lesson')) ?>" aria-label="<?= e($t->text('admin.ladder.save_lesson')) ?>"><?= $template->render('partials/icon', ['icon' => 'save']) ?></button>
                        </form>
                        <form method="post" action="<?= e($chapterPath) ?>/lessons/<?= e((string) $slot) ?>/trainer" class="inline-form">
                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                            <select name="piece" aria-label="<?= e($t->text('admin.ladder.trainer')) ?>">
                                <?php foreach ($pieces as $piece) : ?>
                                    <option value="<?= e($piece) ?>"><?= e($t->text('ladder.piece.' . $piece)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="icon-button" title="<?= e($t->text('admin.ladder.trainer')) ?>" aria-label="<?= e($t->text('admin.ladder.trainer')) ?>"><?= $template->render('partials/icon', ['icon' => 'learn']) ?></button>
                        </form>
                    </details>
                </td>
            </tr>
        <?php endfor; ?>
    </table>
</section>

<?php // ===== 3. Puzzles ===== ?>
<section>
    <h2><?= e($t->text('ladder.kind.puzzles')) ?> (<?= e((string) count($puzzles)) ?>)</h2>
    <p class="muted"><?= e($t->text('admin.ladder.pick_rule', [
        'from' => $puzzleBand[0], 'to' => $puzzleBand[1],
        'themes' => $puzzleThemes === [] ? $t->text('admin.ladder.any_theme') : implode(', ', $puzzleThemes),
    ])) ?></p>
    <form method="post" action="<?= e($chapterPath) ?>/repick">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
        <button type="submit" class="icon-button" title="<?= e($t->text('admin.ladder.repick')) ?>" aria-label="<?= e($t->text('admin.ladder.repick')) ?>"><?= $template->render('partials/icon', ['icon' => 'refresh']) ?></button>
    </form>

    <details>
        <summary><?= e($t->text('admin.ladder.add_puzzle')) ?></summary>
        <form method="post" action="<?= e($chapterPath) ?>/puzzles">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
            <p><label>FEN <input type="text" name="fen" required maxlength="100"></label></p>
            <p><label><?= e($t->text('admin.ladder.moves')) ?> <input type="text" name="moves" required maxlength="200" placeholder="e2e4 e7e5 g1f3"></label></p>
            <p><label><?= e($t->text('admin.ladder.rating')) ?> <input type="number" name="rating" min="0" max="3000" value="<?= e((string) $puzzleBand[0]) ?>"></label></p>
            <button type="submit" class="icon-button" title="<?= e($t->text('admin.ladder.add')) ?>" aria-label="<?= e($t->text('admin.ladder.add')) ?>"><?= $template->render('partials/icon', ['icon' => 'add']) ?></button>
        </form>
    </details>

    <table>
        <thead><tr><th>#</th><th><?= e($t->text('admin.ladder.rating')) ?></th><th><?= e($t->text('admin.ladder.themes')) ?></th><th><?= e($t->text('admin.ladder.source')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($puzzles as $puzzle) : ?>
            <tr>
                <td><?= e((string) $puzzle['position']) ?></td>
                <td><?= e((string) $puzzle['rating']) ?></td>
                <td><?= e(implode(' ', $puzzle['themes'])) ?></td>
                <td><?= e($puzzle['source']) ?></td>
                <td>
                    <form method="post" action="<?= e($chapterPath) ?>/puzzles/<?= e((string) $puzzle['position']) ?>/remove" class="inline-form">
                        <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                        <button type="submit" class="icon-button" title="<?= e($t->text('common.remove')) ?>" aria-label="<?= e($t->text('common.remove')) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'remove']) ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
