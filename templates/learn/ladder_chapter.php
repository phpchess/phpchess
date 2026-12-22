<?php

/**********************
 * ONE LADDER CHAPTER *
 **********************/

/**
 * One ladder chapter.
 *
 * Four tiles, each with what is done so far and a "next" button:
 *   1. lessons (the list below: done ones ticked, empty slots "coming soon");
 *   2. puzzles (the next one not solved);
 *   3. tutor games: the next one not done, started by a form;
 *   4. the final game: what it needs, the opponent, and the start button.
 *
 * The numbers are the player's own, never compared with others.
 *
 * Variables: $chapter (int), $progress (ChapterProgress), $lessons (array<int, array{board_id: int, trainer: string}>: slot => lesson),
 * $puzzleCount (int), $opponentName (string), $opponentRating (int), $basePath, $csrfToken, $t, $template.
 *
 * Shown by LadderController.
 */

use PhpChess\Domain\Ladder\Ladder;

$chapterPath = $basePath . '/learn/ladder/' . $chapter;
$nextPuzzle = 1;
while (in_array($nextPuzzle, $progress->puzzles, true) && $nextPuzzle < $puzzleCount) {
    $nextPuzzle++;
}
?>
<p><a href="<?= e($basePath) ?>/learn/ladder?chapter=<?= e((string) $chapter) ?>"><?= e($t->text('ladder.back_to_map')) ?></a></p>

<?php if ($progress->isPassed()) : ?>
    <p class="notice notice-success"><?= e($t->text('ladder.chapter_passed')) ?></p>
<?php endif; ?>

<div class="ladder-tiles">
    <?php // ===== 1. Lessons ===== ?>
    <section class="ladder-tile">
        <h2><?= e($t->text('ladder.kind.lesson')) ?></h2>
        <p class="ladder-count"><?= e((string) count($progress->lessons)) ?> / <?= e((string) Ladder::LESSONS_PER_CHAPTER) ?></p>
    </section>

    <?php // ===== 2. Puzzles (none in chapters 1-5) =====?>
    <?php if ($puzzleCount > 0) : ?>
        <section class="ladder-tile">
            <h2><?= e($t->text('ladder.kind.puzzles')) ?></h2>
            <p class="ladder-count"><?= e((string) count($progress->puzzles)) ?> / <?= e((string) $puzzleCount) ?></p>
            <p><a class="button" href="<?= e($chapterPath) ?>/puzzles/<?= e((string) $nextPuzzle) ?>"><?= $template->render('partials/icon', ['icon' => 'puzzle']) ?> <?= e($t->text('ladder.next_puzzle')) ?></a></p>
        </section>
    <?php endif; ?>

    <?php // ===== 3. Tutor games =====?>
    <section class="ladder-tile" id="tutor">
        <h2><?= e($t->text('ladder.kind.tutor')) ?></h2>
        <p class="ladder-count"><?= e((string) count($progress->tutorGames)) ?> / <?= e((string) Ladder::TUTOR_GAMES_PER_CHAPTER) ?></p>
        <?php if (!Ladder::tutorGamesAreBuilt()) : ?>
            <p class="muted"><?= e($t->text('ladder.coming_soon')) ?></p>
        <?php else : ?>
            <p class="muted"><?= e($t->text('ladder.tutor_intro')) ?></p>
            <?php // The first tutor game not yet done; all done: the first again.?>
            <?php $nextTutorGame = 1; ?>
            <?php while ($nextTutorGame < Ladder::TUTOR_GAMES_PER_CHAPTER && in_array($nextTutorGame, $progress->tutorGames, true)) : ?>
                <?php $nextTutorGame++; ?>
            <?php endwhile; ?>
            <form method="post" action="<?= e($chapterPath) ?>/tutor/<?= e((string) $nextTutorGame) ?>">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <button type="submit" class="icon-button" title="<?= e($t->text('ladder.tutor_play', ['number' => $nextTutorGame])) ?>" aria-label="<?= e($t->text('ladder.tutor_play', ['number' => $nextTutorGame])) ?>" data-confirm><?= $template->render('partials/icon', ['icon' => 'play']) ?></button>
            </form>
            <p class="muted"><?= e($t->text('ladder.tutor_counts')) ?></p>
        <?php endif; ?>
    </section>

    <?php // ===== 4. The final game =====?>
    <section class="ladder-tile">
        <h2><?= e($t->text('ladder.kind.final')) ?></h2>
        <?php if ($progress->finalResult !== '') : ?>
            <p><?= e($t->text('ladder.final_result.' . $progress->finalResult)) ?></p>
        <?php endif; ?>
        <?php if ($progress->isFinalOpen(count($lessons), $puzzleCount)) : ?>
            <?php if ($opponentName !== '') : ?>
                <p><?= e($t->text('ladder.final_opponent', ['name' => $opponentName, 'rating' => $opponentRating])) ?></p>
            <?php endif; ?>
            <p class="muted"><?= e($t->text('ladder.final_earnest')) ?></p>
            <form method="post" action="<?= e($chapterPath) ?>/final">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <button type="submit" class="icon-button" title="<?= e($t->text($progress->finalGameId > 0 && $progress->finalResult === '' ? 'ladder.final_continue' : 'ladder.final_start')) ?>" aria-label="<?= e($t->text($progress->finalGameId > 0 && $progress->finalResult === '' ? 'ladder.final_continue' : 'ladder.final_start')) ?>"<?= $progress->finalGameId > 0 && $progress->finalResult === '' ? '' : ' data-confirm' ?>><?= $template->render('partials/icon', ['icon' => 'play']) ?></button>
            </form>
        <?php else : ?>
            <p class="muted"><?= e($t->text(Ladder::tutorGamesAreBuilt() ? 'ladder.final_needs' : ($puzzleCount > 0 ? 'ladder.final_needs_no_tutor' : 'ladder.final_needs_lessons'), [
                'lessons' => Ladder::lessonsForFinal(count($lessons)), 'puzzles' => Ladder::puzzlesForFinal($puzzleCount), 'games' => Ladder::TUTOR_GAMES_FOR_FINAL,
            ])) ?></p>
        <?php endif; ?>
    </section>
</div>

<?php // ===== The lessons, in order ===== ?>
<h2><?= e($t->text('ladder.kind.lesson')) ?></h2>
<ol class="plain-list">
    <?php for ($slot = 1; $slot <= Ladder::LESSONS_PER_CHAPTER; $slot++) : ?>
        <li>
            <?php if (isset($lessons[$slot])) : ?>
                <a href="<?= e($chapterPath) ?>/lessons/<?= e((string) $slot) ?>"><?= e($t->text('ladder.dot.lesson', ['number' => $slot])) ?></a>
                <?php if (in_array($slot, $progress->lessons, true)) : ?> ✓<?php endif; ?>
            <?php else : ?>
                <span class="muted"><?= e($t->text('ladder.dot.lesson', ['number' => $slot])) ?> – <?= e($t->text('ladder.coming_soon')) ?></span>
            <?php endif; ?>
        </li>
    <?php endfor; ?>
</ol>
