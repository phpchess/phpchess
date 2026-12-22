<?php

/*****************************************
 * THE LADDER'S RULES WITHOUT A DATABASE *
 *****************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Ladder;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Ladder\ChapterProgress;
use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\Ladder\LadderBook;
use PhpChess\Domain\Ladder\LadderMap;
use PhpChess\Domain\Ladder\PieceTrainer;
use PhpChess\Domain\Play\Games;
use PhpChess\Domain\Puzzles\PuzzleSet;
use PHPUnit\Framework\TestCase;

/**
 * The ladder's rules without a database: chapters and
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

    public function testChapterLabelsAndFirstTopics(): void
    {
        self::assertSame('0–100', Ladder::chapterLabel(1));
        self::assertSame('700', Ladder::chapterLabel(7));
        self::assertSame('2000', Ladder::chapterLabel(20));
        self::assertSame('knight', Ladder::FIRST_CHAPTER_TOPICS[3], 'A194: 200-300 is the knight.');
        self::assertSame('stop', Ladder::FIRST_CHAPTER_TOPICS[6]);
    }

    public function testThePieceTrainerHasTasksForEveryPiece(): void
    {
        foreach (array_keys(PieceTrainer::PIECES) as $piece) {
            $tasks = PieceTrainer::tasksFor($piece);
            self::assertNotSame([], $tasks, $piece);
            self::assertSame('explore', $tasks[0]['kind']);
        }
        self::assertSame([], PieceTrainer::tasksFor('dragon'));
    }

    public function testPuzzlesFromTheBundledSet(): void
    {
        $all = (new PuzzleSet())->all();
        foreach ([1, 3, 5] as $chapter) {
            self::assertSame([], Ladder::pickPuzzles($chapter, $all), "No puzzles in chapter {$chapter} (A195).");
        }
        $mates = Ladder::pickPuzzles(6, $all);
        self::assertNotSame([], $mates);
        foreach ($mates as $puzzle) {
            self::assertContains('mateIn1', $puzzle['themes'], 'Chapter 6 is mate in 1 only (A195).');
        }
        foreach ([9, 12, 20] as $chapter) {
            $picked = Ladder::pickPuzzles($chapter, $all);
            self::assertCount(Ladder::PUZZLES_PER_CHAPTER, $picked, "chapter {$chapter}");
            self::assertCount(Ladder::PUZZLES_PER_CHAPTER, array_unique(array_column($picked, 'id')), "no repeats in chapter {$chapter}");
        }
        // The pick is fixed: the same every time (every player sees the same).
        self::assertSame(Ladder::pickPuzzles(9, $all), Ladder::pickPuzzles(9, $all));
        // The final game asks for 70 %, and nothing without puzzles.
        self::assertSame(70, Ladder::puzzlesForFinal(100));
        self::assertSame(29, Ladder::puzzlesForFinal(41));
        self::assertSame(0, Ladder::puzzlesForFinal(0));
        self::assertSame(2, Ladder::lessonsForFinal(2));
        self::assertSame(15, Ladder::lessonsForFinal(20));
    }

    public function testTheFinalGameOpensAndAWinOrDrawPasses(): void
    {
        $progress = new ChapterProgress(3);
        self::assertFalse($progress->isFinalOpen(20, 100));
        for ($slot = 1; $slot <= Ladder::LESSONS_FOR_FINAL; $slot++) {
            $progress = $progress->withLesson($slot)->withLesson($slot);
        }
        self::assertCount(Ladder::LESSONS_FOR_FINAL, $progress->lessons, 'A lesson counts once.');
        for ($position = 1; $position <= Ladder::PUZZLES_FOR_FINAL; $position++) {
            $progress = $progress->withPuzzle($position);
        }
        self::assertFalse($progress->isFinalOpen(20, 100), 'Tutor games are asked for too (Tutor-10).');
        for ($slot = 1; $slot <= Ladder::TUTOR_GAMES_FOR_FINAL; $slot++) {
            $progress = $progress->withTutorGame($slot)->withTutorGame($slot);
        }
        self::assertCount(Ladder::TUTOR_GAMES_FOR_FINAL, $progress->tutorGames, 'A tutor game counts once.');
        self::assertTrue($progress->isFinalOpen(20, 100));
        $fewLessons = (new ChapterProgress(1))->withLesson(1)->withLesson(2);
        for ($slot = 1; $slot <= Ladder::TUTOR_GAMES_FOR_FINAL; $slot++) {
            $fewLessons = $fewLessons->withTutorGame($slot);
        }
        self::assertTrue($fewLessons->isFinalOpen(2, 0), 'A chapter with 2 lessons and no puzzles (A195).');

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

    public function testTheMapShowsOneChapterInRowsOfTen(): void
    {
        $map = LadderMap::build(true, (new ChapterProgress(7))->withLesson(1), [1, 2, 3], 100);
        self::assertCount(41, $map['dots']);
        self::assertSame(LadderMap::DONE, $map['dots'][0]['state'], 'Lesson 1 done.');
        self::assertSame(LadderMap::NEXT, $map['dots'][1]['state'], 'Lesson 2 is next.');
        self::assertSame(LadderMap::OPEN, $map['dots'][3]['state'], 'Tutor game 1 is open (Tutor-10).');
        $withTutorGame = LadderMap::build(true, (new ChapterProgress(7))->withTutorGame(1), [1, 2, 3], 100);
        self::assertSame(LadderMap::DONE, $withTutorGame['dots'][3]['state'], 'Tutor game 1 done.');
        self::assertSame(LadderMap::OPEN, $map['dots'][4]['state'], 'Lesson 3 is there.');
        self::assertSame(LadderMap::SOON, $map['dots'][5]['state'], 'Lesson 4 is not there yet.');
        self::assertSame(LadderMap::FINAL, $map['dots'][40]['kind']);
        // Ten in a row; the second row runs back.
        self::assertSame($map['dots'][0]['y'], $map['dots'][9]['y']);
        self::assertSame($map['dots'][9]['x'], $map['dots'][10]['x']);
        self::assertGreaterThan($map['dots'][9]['y'], $map['dots'][10]['y']);

        $closed = LadderMap::build(false, new ChapterProgress(2), [], 0);
        self::assertSame(LadderMap::LOCKED, $closed['dots'][0]['state']);
        self::assertCount(31, $closed['dots'], 'No puzzle dots without puzzles (A195).');
        self::assertSame(2, LadderMap::puzzleDotOf(11));
        self::assertSame(1, LadderMap::puzzleDotOf(10));
    }

    public function testTheTutorGamesRules(): void
    {
        // Chapters 1-6: small start positions, the student White; then the normal start, colours in turn.
        self::assertSame(Ladder::TUTOR_START_FENS[3], Ladder::tutorStartFen(3));
        self::assertSame('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1', Ladder::tutorStartFen(7));
        self::assertSame('w', Ladder::tutorColour(2, 2));
        self::assertSame('w', Ladder::tutorColour(8, 1));
        self::assertSame('b', Ladder::tutorColour(8, 2));
        foreach (Ladder::TUTOR_START_FENS as $fen) {
            Games::checkedStartPosition($fen);
        }

        // Themes and gentle games.
        self::assertSame(['wins_hanging'], Ladder::tutorThemes(1));
        self::assertContains('mate', Ladder::tutorThemes(6));
        self::assertContains('fork', Ladder::tutorThemes(12));
        self::assertTrue(Ladder::isSafeTutorGame(10, 3));
        self::assertFalse(Ladder::isSafeTutorGame(10, 4));
        self::assertFalse(Ladder::isSafeTutorGame(11, 1));
    }
}
