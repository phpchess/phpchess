<?php
/**
 * The ladder map (Tutor-9, TU-05, A190-A192).
 *
 * Two parts side by side:
 *   1. the map: the chosen chapter's 41 dots on a winding line, like a
 *      board game (LadderMap), and never more than one chapter (A191);
 *      done dots filled, the next one ringed. A chapter not yet open is
 *      greyed with "not yet open" over it. The icons (A192): the tutor's
 *      face for a lesson, 2x2 squares with "?" for puzzles, 2x2 squares
 *      with a queen for a game; the final game's dot is larger.
 *   2. the chapters on the right: 2000 at the top, "0–100" at the bottom.
 *
 * Progress is the player's own; nothing here compares players (A128).
 *
 * Variables: $chapter (int, the chapter shown), $highestOpen (int), $progress (array<int, ChapterProgress>),
 * $map (array{dots: list<array{kind: string, number: int, state: string, x: int, y: int}>, height: int}),
 * $tutorFace (string, the address of the tutor's face), $basePath, $csrfToken, $t, $template.
 */

use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\Ladder\LadderMap;

$isOpen = $chapter <= $highestOpen;
$solved = isset($progress[$chapter]) ? $progress[$chapter]->puzzles : [];
$chapterPath = $basePath . '/learn/ladder/' . $chapter;

/**
 * Where a dot leads: a lesson, the first unsolved puzzle of its ten, or
 * the chapter page (tutor games and the final game). '' = nowhere yet.
 *
 * @param array{kind: string, number: int, state: string} $dot
 */
$linkOf = static function (array $dot) use ($chapterPath, $solved): string {
    if (in_array($dot['state'], [LadderMap::LOCKED, LadderMap::SOON], true)) {
        return '';
    }
    if ($dot['kind'] === LadderMap::LESSON) {
        return $chapterPath . '/lessons/' . $dot['number'];
    }
    if ($dot['kind'] === LadderMap::PUZZLES) {
        $first = LadderMap::firstPuzzleOf($dot['number']);
        for ($position = $first; $position < $first + 10; $position++) {
            if (!in_array($position, $solved, true)) {
                return $chapterPath . '/puzzles/' . $position;
            }
        }

        return $chapterPath . '/puzzles/' . $first;
    }
    if ($dot['kind'] === LadderMap::TUTOR_GAME) {
        return $chapterPath . '#tutor';
    }

    return $chapterPath;
};
?>
<h1><?= e($t->text('ladder.chapter_name', ['chapter' => $chapter, 'from' => Ladder::bottomOf($chapter), 'to' => Ladder::topOf($chapter)])) ?></h1>
<?php if (isset(Ladder::FIRST_CHAPTER_TOPICS[$chapter])) : ?>
    <p class="muted"><?= e($t->text('ladder.topic.' . Ladder::FIRST_CHAPTER_TOPICS[$chapter])) ?></p>
<?php endif; ?>

<div class="ladder">
    <?php // ===== 1. The map: one chapter ===== ?>
    <div class="ladder-map<?= $isOpen ? '' : ' is-locked' ?>">
        <?php if (!$isOpen) : ?>
            <p class="ladder-locked-note"><?= e($t->text('ladder.not_open_long')) ?></p>
        <?php endif; ?>
        <svg viewBox="0 0 <?= e((string) LadderMap::WIDTH) ?> <?= e((string) $map['height']) ?>" role="img" aria-label="<?= e($t->text('ladder.map_label', ['chapter' => $chapter])) ?>">
            <defs>
                <?php // The 2x2 squares (A192), from -1 to 1, scaled to the dot and cut to its circle. ?>
                <g id="ladder-squares">
                    <rect class="ladder-square-light" x="-1" y="-1" width="2" height="2"/>
                    <rect class="ladder-square-dark" x="-1" y="-1" width="1" height="1"/>
                    <rect class="ladder-square-dark" x="0" y="0" width="1" height="1"/>
                </g>
                <clipPath id="ladder-clip-small"><circle cx="0" cy="0" r="<?= e((string) LadderMap::RADIUS) ?>"/></clipPath>
                <clipPath id="ladder-clip-final"><circle cx="0" cy="0" r="<?= e((string) LadderMap::FINAL_RADIUS) ?>"/></clipPath>
            </defs>

            <?php // The line through the dots ?>
            <?php foreach ($map['dots'] as $index => $dot) : ?>
                <?php if ($index > 0) : ?>
                    <?php $previous = $map['dots'][$index - 1]; ?>
                    <line class="ladder-path<?= $isOpen ? '' : ' is-locked' ?>" x1="<?= e((string) $previous['x']) ?>" y1="<?= e((string) $previous['y']) ?>" x2="<?= e((string) $dot['x']) ?>" y2="<?= e((string) $dot['y']) ?>"/>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php // The dots ?>
            <?php foreach ($map['dots'] as $dot) : ?>
                <?php
                $link = $isOpen ? $linkOf($dot) : '';
                $label = $t->text('ladder.dot.' . $dot['kind'], ['number' => $dot['number']]) . ' – ' . $t->text('ladder.state.' . $dot['state']);
                $isFinal = $dot['kind'] === LadderMap::FINAL;
                $radius = $isFinal ? LadderMap::FINAL_RADIUS : LadderMap::RADIUS;
                $clip = $isFinal ? 'url(#ladder-clip-final)' : 'url(#ladder-clip-small)';
                ?>
                <?php if ($link !== '') : ?><a href="<?= e($link) ?>" aria-label="<?= e($label) ?>"><?php endif; ?>
                <g class="ladder-dot ladder-dot-<?= e($dot['kind']) ?> is-<?= e($dot['state']) ?>" transform="translate(<?= e((string) $dot['x']) ?> <?= e((string) $dot['y']) ?>)">
                    <title><?= e($label) ?></title>
                    <circle class="ladder-dot-back" r="<?= e((string) $radius) ?>"/>
                    <?php if ($dot['kind'] === LadderMap::LESSON) : ?>
                        <image href="<?= e($tutorFace) ?>" x="<?= e((string) -LadderMap::RADIUS) ?>" y="<?= e((string) -LadderMap::RADIUS) ?>" width="<?= e((string) (2 * LadderMap::RADIUS)) ?>" height="<?= e((string) (2 * LadderMap::RADIUS)) ?>" clip-path="<?= e($clip) ?>" preserveAspectRatio="xMidYMid slice"/>
                    <?php else : ?>
                        <g clip-path="<?= e($clip) ?>"><use href="#ladder-squares" transform="scale(<?= e((string) $radius) ?>)"/></g>
                        <text class="ladder-dot-sign<?= $isFinal ? ' is-final' : '' ?>" y="<?= $isFinal ? '7' : '5' ?>"><?= e($dot['kind'] === LadderMap::PUZZLES ? '?' : '♛') ?></text>
                    <?php endif; ?>
                    <circle class="ladder-dot-ring" r="<?= e((string) $radius) ?>"/>
                </g>
                <?php if ($link !== '') : ?></a><?php endif; ?>
            <?php endforeach; ?>
        </svg>
        <?php if ($isOpen) : ?>
            <p><a href="<?= e($chapterPath) ?>"><?= e($t->text('ladder.chapter_details')) ?></a></p>
        <?php endif; ?>
    </div>

    <?php // ===== 2. The chapters, highest at the top ===== ?>
    <nav class="ladder-levels" aria-label="<?= e($t->text('ladder.levels')) ?>">
        <?php for ($number = Ladder::CHAPTERS; $number >= 1; $number--) : ?>
            <?php $isPassed = isset($progress[$number]) && $progress[$number]->isPassed(); ?>
            <a class="ladder-level<?= $number === $chapter ? ' is-current' : '' ?><?= $number <= $highestOpen ? '' : ' is-locked' ?>"
               href="<?= e($basePath) ?>/learn/ladder?chapter=<?= e((string) $number) ?>"<?= $number === $chapter ? ' aria-current="page"' : '' ?>>
                <?= e(Ladder::chapterLabel($number)) ?>
                <?php if ($isPassed) : ?><span class="ladder-star" aria-label="<?= e($t->text('ladder.passed')) ?>">★</span><?php endif; ?>
            </a>
        <?php endfor; ?>
    </nav>
</div>
