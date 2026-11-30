<?php
/**
 * The ladder map (Tutor-9, TU-05, A190).
 *
 * Two parts side by side (one under the other on a narrow phone):
 *   1. the map: the chosen level's chapters as a winding line of dots,
 *      like a board game (LadderMap); done dots filled, the next one ringed;
 *      a chapter not yet open is greyed with "not yet open" over it;
 *   2. the levels on the right: 2000 at the top, "0–600" at the bottom.
 *
 * Progress is the player's own; nothing here compares players (A128).
 *
 * Variables: $levels (array<int, list<int>>, Ladder::levels()), $level (int, the level shown),
 * $highestOpen (int), $progress (array<int, ChapterProgress>),
 * $map (array{dots: list<array{chapter: int, kind: string, number: int, state: string, x: int, y: int}>, headings: list<array{chapter: int, y: int, isOpen: bool}>, height: int}),
 * $basePath, $csrfToken, $t, $template.
 */

use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\Ladder\LadderMap;

/**
 * Where a dot leads: a lesson, the first unsolved puzzle of its ten, or
 * the chapter page (tutor games and the final game). '' = nowhere yet.
 *
 * @param array{chapter: int, kind: string, number: int, state: string} $dot
 */
$linkOf = static function (array $dot) use ($basePath, $progress): string {
    if (in_array($dot['state'], [LadderMap::LOCKED, LadderMap::SOON], true)) {
        return '';
    }
    $chapterPath = $basePath . '/learn/ladder/' . $dot['chapter'];
    if ($dot['kind'] === LadderMap::LESSON) {
        return $chapterPath . '/lessons/' . $dot['number'];
    }
    if ($dot['kind'] === LadderMap::PUZZLES) {
        $first = LadderMap::firstPuzzleOf($dot['number']);
        $solved = isset($progress[$dot['chapter']]) ? $progress[$dot['chapter']]->puzzles : [];
        for ($position = $first; $position < $first + 10; $position++) {
            if (!in_array($position, $solved, true)) {
                return $chapterPath . '/puzzles/' . $position;
            }
        }

        return $chapterPath . '/puzzles/' . $first;
    }

    return $chapterPath;
};

// The line through the dots, chapter by chapter (no line between chapters).
$lines = [];
foreach ($map['dots'] as $index => $dot) {
    $previous = $map['dots'][$index - 1] ?? null;
    if ($previous !== null && $previous['chapter'] === $dot['chapter']) {
        $lines[] = [$previous['x'], $previous['y'], $dot['x'], $dot['y'], $dot['state'] === LadderMap::LOCKED];
    }
}
?>
<h1><?= e($t->text('ladder.title')) ?></h1>
<p class="muted"><?= e($t->text('ladder.intro')) ?></p>

<div class="ladder">
    <?php // ===== 1. The map ===== ?>
    <div class="ladder-map<?= $map['headings'][0]['isOpen'] ? '' : ' is-locked' ?>">
        <?php if (!$map['headings'][0]['isOpen']) : ?>
            <p class="ladder-locked-note"><?= e($t->text('ladder.not_open_long')) ?></p>
        <?php endif; ?>
        <svg viewBox="0 0 <?= e((string) LadderMap::WIDTH) ?> <?= e((string) $map['height']) ?>" role="img" aria-label="<?= e($t->text('ladder.map_label', ['level' => Ladder::levelLabel($level)])) ?>">
            <?php foreach ($lines as [$x1, $y1, $x2, $y2, $isLocked]) : ?>
                <line class="ladder-path<?= $isLocked ? ' is-locked' : '' ?>" x1="<?= e((string) $x1) ?>" y1="<?= e((string) $y1) ?>" x2="<?= e((string) $x2) ?>" y2="<?= e((string) $y2) ?>"/>
            <?php endforeach; ?>

            <?php foreach ($map['headings'] as $heading) : ?>
                <text class="ladder-heading<?= $heading['isOpen'] ? '' : ' is-locked' ?>" x="10" y="<?= e((string) $heading['y']) ?>">
                    <?= e($t->text('ladder.chapter_name', ['chapter' => $heading['chapter'], 'from' => Ladder::bottomOf($heading['chapter']), 'to' => Ladder::topOf($heading['chapter'])])) ?><?php if (!$heading['isOpen']) : ?> · <?= e($t->text('ladder.not_open')) ?><?php endif; ?>
                </text>
            <?php endforeach; ?>

            <?php foreach ($map['dots'] as $dot) : ?>
                <?php
                $link = $linkOf($dot);
                $label = $t->text('ladder.dot.' . $dot['kind'], ['number' => $dot['number']]) . ' – ' . $t->text('ladder.state.' . $dot['state']);
                ?>
                <?php if ($link !== '') : ?><a href="<?= e($link) ?>" aria-label="<?= e($label) ?>"><?php endif; ?>
                <g class="ladder-dot ladder-dot-<?= e($dot['kind']) ?> is-<?= e($dot['state']) ?>">
                    <title><?= e($label) ?></title>
                    <circle cx="<?= e((string) $dot['x']) ?>" cy="<?= e((string) $dot['y']) ?>" r="<?= $dot['kind'] === LadderMap::FINAL ? '20' : '15' ?>"/>
                    <text x="<?= e((string) $dot['x']) ?>" y="<?= e((string) $dot['y'] + 5) ?>"><?= e($t->text('ladder.dot_mark.' . $dot['kind'])) ?></text>
                </g>
                <?php if ($link !== '') : ?></a><?php endif; ?>
            <?php endforeach; ?>
        </svg>
        <p class="ladder-key">
            <?php foreach ([LadderMap::LESSON, LadderMap::PUZZLES, LadderMap::TUTOR_GAME, LadderMap::FINAL] as $kind) : ?>
                <span><strong><?= e($t->text('ladder.dot_mark.' . $kind)) ?></strong> <?= e($t->text('ladder.kind.' . $kind)) ?></span>
            <?php endforeach; ?>
        </p>
    </div>

    <?php // ===== 2. The levels, highest at the top ===== ?>
    <nav class="ladder-levels" aria-label="<?= e($t->text('ladder.levels')) ?>">
        <?php foreach (array_reverse($levels, true) as $levelNumber => $chapters) : ?>
            <?php
            $isOpen = $chapters[0] <= $highestOpen;
            $passed = count(array_filter($chapters, static fn (int $chapter): bool => isset($progress[$chapter]) && $progress[$chapter]->isPassed()));
            ?>
            <a class="ladder-level<?= $levelNumber === $level ? ' is-current' : '' ?><?= $isOpen ? '' : ' is-locked' ?>"
               href="<?= e($basePath) ?>/learn/ladder?level=<?= e((string) $levelNumber) ?>"<?= $levelNumber === $level ? ' aria-current="page"' : '' ?>>
                <?= e(Ladder::levelLabel($levelNumber)) ?>
                <?php if ($passed === count($chapters)) : ?><span class="ladder-star" aria-label="<?= e($t->text('ladder.passed')) ?>">★</span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
</div>
