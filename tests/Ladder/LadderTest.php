<?php

declare(strict_types=1);

namespace PhpChess\Tests\Ladder;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Ladder\ChapterProgress;
use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\Ladder\LadderBook;
use PhpChess\Domain\Ladder\LadderMap;
use PhpChess\Domain\Puzzles\PuzzleSet;
use PHPUnit\Framework\TestCase;

/**
 * The ladder's rules without a database (Tutor-9, A186-A190): chapters and
 * ratings, picking puzzles, opening the final game and the next chapter,
 * the starting chapter, own puzzles and the map's dots.
 */
final class LadderTest extends TestCase
{
    public function testChaptersAndRatings(): void
    {
        self::assertSame(1, Ladder::chapterForRating(0));
        self::assertSame(7, Ladder::chapterForRating(650));
        self::assertSame(20, Ladder::chapterForRating(2400));
        self::assertSame(600, Ladder::bottomOf(7));
        self::assertSame(2000, Ladder::topOf(20));
        self::assertSame(800, Ladder::finalOpponentRating(7), 'The final opponent plays 100 above the chapter (A189).');
    }

    public function testLevelsPutTheFirstSixChaptersTogether(): void
    {
        $levels = Ladder::levels();
        self::assertSame([1, 2, 3, 4, 5, 6], $levels[1]);
        self::assertSame([20], $levels[15]);
        self::assertCount(15, $levels);
        self::assertSame('0–600', Ladder::levelLabel(1));
        self::assertSame('700', Ladder::levelLabel(2));
        self::assertSame(1, Ladder::levelOf(4));
        self::assertSame(15, Ladder::levelOf(20));
    }

    public function testEveryChapterGetsAHundredPuzzlesFromTheBundledSet(): void
    {
        $all = (new PuzzleSet())->all();
        foreach ([1, 6, 7, 9, 12, 20] as $chapter) {
            $picked = Ladder::pickPuzzles($chapter, $all);
            self::assertCount(Ladder::PUZZLES_PER_CHAPTER, $picked, "chapter {$chapter}");
            self::assertCount(Ladder::PUZZLES_PER_CHAPTER, array_unique(array_column($picked, 'id')), "no repeats in chapter {$chapter}");
        }
        // The pick is fixed: the same every time (every player sees the same).
        self::assertSame(Ladder::pickPuzzles(9, $all), Ladder::pickPuzzles(9, $all));
        // The first chapters prefer simple themes (A186).
        $first = Ladder::pickPuzzles(1, $all)[0];
        self::assertNotSame([], array_intersect(['mateIn1', 'hangingPiece'], $first['themes']));
    }

    public function testTheFinalGameOpensAndAWinOrDrawPasses(): void
    {
        $progress = new ChapterProgress(3);
        self::assertFalse($progress->isFinalOpen());
        for ($slot = 1; $slot <= Ladder::LESSONS_FOR_FINAL; $slot++) {
            $progress = $progress->withLesson($slot)->withLesson($slot);
        }
        self::assertCount(Ladder::LESSONS_FOR_FINAL, $progress->lessons, 'A lesson counts once.');
        for ($position = 1; $position <= Ladder::PUZZLES_FOR_FINAL; $position++) {
            $progress = $progress->withPuzzle($position);
        }
        self::assertTrue($progress->isFinalOpen(), 'Without Tutor-10, lessons and puzzles open the final game.');

        $lost = $progress->withFinalGame(12)->withFinalResult(ChapterProgress::LOST, 1000);
        self::assertFalse($lost->isPassed());
        $drawn = $lost->withFinalGame(13)->withFinalResult(ChapterProgress::DRAWN, 2000);
        self::assertTrue($drawn->isPassed());
        self::assertSame(2000, $drawn->passedAt);
        self::assertTrue($drawn->withFinalGame(14)->withFinalResult(ChapterProgress::LOST, 3000)->isPassed(), 'A pass is kept.');
    }

    public function testTheHighestOpenChapter(): void
    {
        self::assertSame(1, Ladder::highestOpen(1, []));
        self::assertSame(7, Ladder::highestOpen(7, []));
        $passed = (new ChapterProgress(8))->withFinalGame(1)->withFinalResult(ChapterProgress::WON, 100);
        self::assertSame(9, Ladder::highestOpen(7, [8 => $passed]));
        $top = (new ChapterProgress(20))->withFinalGame(1)->withFinalResult(ChapterProgress::WON, 100);
        self::assertSame(20, Ladder::highestOpen(1, [20 => $top]));
    }

    public function testTheStartingChapter(): void
    {
        self::assertSame(1, Ladder::startChapter(null, 600));
        self::assertSame(1, Ladder::startChapter(['rating' => 600, 'games_played' => 0], 600), 'The plain start value says nothing yet.');
        self::assertSame(14, Ladder::startChapter(['rating' => 1300, 'games_played' => 0], 600), 'A strength-test start value counts.');
        self::assertSame(9, Ladder::startChapter(['rating' => 812, 'games_played' => 4], 600));
    }

    public function testOwnPuzzlesAreCheckedWithOurRules(): void
    {
        $fen = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';
        $puzzle = LadderBook::checkOwnPuzzle($fen, 'e2e4 e7e5  g1f3', 650);
        self::assertSame(['e2e4', 'e7e5', 'g1f3'], $puzzle['moves']);
        self::assertSame('admin', $puzzle['source']);

        foreach ([[$fen, 'e2e5 e7e5'], [$fen, 'e2e4'], ['not a fen', 'e2e4 e7e5']] as [$badFen, $moves]) {
            try {
                LadderBook::checkOwnPuzzle($badFen, $moves, 600);
                self::fail('Refused: ' . $moves);
            } catch (ActionRefused $refusal) {
                self::assertSame('ladder.admin.bad_puzzle', $refusal->languageKey);
            }
        }
    }

    public function testTheMapHasFortyOneDotsPerChapter(): void
    {
        $map = LadderMap::build([1, 2], 1, [1 => (new ChapterProgress(1))->withLesson(1)], [1 => 3]);
        self::assertCount(82, $map['dots']);
        self::assertSame(LadderMap::DONE, $map['dots'][0]['state'], 'Lesson 1 done.');
        self::assertSame(LadderMap::NEXT, $map['dots'][1]['state'], 'Lesson 2 is next.');
        self::assertSame(LadderMap::SOON, $map['dots'][3]['state'], 'Tutor games come with Tutor-10.');
        self::assertSame(LadderMap::OPEN, $map['dots'][4]['state'], 'Lesson 3 is there.');
        self::assertSame(LadderMap::SOON, $map['dots'][5]['state'], 'Lesson 4 is not there yet.');
        self::assertSame(LadderMap::FINAL, $map['dots'][40]['kind']);
        self::assertSame(LadderMap::LOCKED, $map['dots'][41]['state'], 'Chapter 2 is not open yet.');
        self::assertFalse($map['headings'][1]['isOpen']);
    }
}
