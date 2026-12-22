<?php

/********************************
 * THE LADDER THROUGH THE PAGES *
 ********************************/

declare(strict_types=1);

namespace PhpChess\Tests\Ladder;

use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Ladder\ChapterProgress;
use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\System\FeatureSwitches;
use PhpChess\Infra\Ladder\LadderRepository;
use PhpChess\Kernel\PlayParts;
use PhpChess\Tests\Support\InstalledSite;
use PHPUnit\Framework\TestCase;

/**
 * The ladder through the pages: the first fill, the map,
 * closed chapters, lessons and puzzles counted, the final game opening the
 * next chapter, the admin page, and the switch.
 */
final class LadderPagesTest extends TestCase
{
    private InstalledSite $site;
    private PlayParts $play;
    private LadderRepository $ladder;

    protected function setUp(): void
    {
        $this->site = new InstalledSite($this);
        $this->play = new PlayParts($this->site->database, $this->site->settings());
        $this->ladder = new LadderRepository($this->site->database);
        $this->site->createUser('anna');
        $this->site->createUser('root', User::ROLE_ADMIN);
    }

    protected function tearDown(): void
    {
        if (isset($this->site)) {
            $this->site->remove();
        }
    }

    public function testTheMapFillsTheLadderAndShowsChapterOne(): void
    {
        $anna = $this->site->loggedInBrowser('anna');
        $map = $anna->get('/learn/ladder');
        self::assertSame(200, $map->status);
        self::assertStringContainsString('Chapter 1 · 0–100', $map->body);
        self::assertStringContainsString('/learn/ladder/1/lessons/1', $map->body);

        // The first fill: no puzzles in chapters 1-5, mate in 1 in chapter 6,
        // 100 in the top chapter; sample lessons: the pawn and king trainers in
        // chapter 1, the STOP boards in chapter 6.
        $counts = $this->ladder->puzzleCounts();
        self::assertArrayNotHasKey(1, $counts);
        self::assertArrayNotHasKey(5, $counts);
        self::assertGreaterThan(0, $counts[6]);
        self::assertSame(Ladder::PUZZLES_PER_CHAPTER, $counts[20]);
        self::assertStringNotContainsString('/learn/ladder/1/puzzles/', $map->body, 'Chapter 1 has no puzzle dots.');
        self::assertSame(['pawn', 'king'], array_column($this->ladder->lessons(1), 'trainer'));
        self::assertCount(3, $this->ladder->lessons(6));

        // A chapter not yet open is shown greyed; it can't be opened.
        self::assertStringContainsString('Not yet open', $anna->get('/learn/ladder', ['chapter' => '7'])->body);
        self::assertSame(404, $anna->get('/learn/ladder/7')->status);
        self::assertSame(404, $anna->postJson('/learn/ladder/7/puzzles/1/solved')->status);
    }

    public function testLessonsAndPuzzlesAreCounted(): void
    {
        $anna = $this->site->loggedInBrowser('anna');
        $anna->get('/learn/ladder');
        // Lesson 1 is the pawn trainer.
        self::assertStringContainsString('data-piece="P"', $anna->get('/learn/ladder/1/lessons/1')->body);

        // A study-board lesson opens the board, readable by every member.
        $root = $this->site->loggedInBrowser('root', true);
        $root->get('/admin/ladder', ['chapter' => '1']);
        $root->post('/admin/ladder/1/lessons/3', ['pgn' => '[Event "Knights"]' . PHP_EOL . PHP_EOL . '1. Nf3 Nf6 *']);
        $boardId = $this->ladder->lessons(1)[3]['board_id'];
        self::assertSame("/chess/learn/boards/{$boardId}", $anna->get('/learn/ladder/1/lessons/3')->header('Location'));
        self::assertSame(200, $anna->get("/learn/boards/{$boardId}")->status);

        self::assertSame([1, 3], $this->ladder->chapterProgress($this->userId('anna'), 1)->lessons);

        // Puzzles: chapter 8 opens once chapter 7 is passed.
        $passed = (new ChapterProgress(7))->withFinalGame(1)->withFinalResult(ChapterProgress::WON, time());
        $this->ladder->saveProgress($this->userId('anna'), $passed);
        $puzzle = $anna->get('/learn/ladder/8/puzzles/1')->body;
        self::assertStringContainsString('data-solved-url=', $puzzle);
        self::assertStringContainsString('/learn/ladder?chapter=8', $puzzle, 'Back and Finished lead to the map (A193).');
        self::assertStringContainsString('data-next-url="/chess/learn/ladder?chapter=8"', $anna->get('/learn/ladder/8/puzzles/10')->body, 'After the tenth puzzle, back to the map.');
        $answer = json_decode($anna->postJson('/learn/ladder/8/puzzles/1/solved')->body, true);
        self::assertIsArray($answer);
        self::assertSame(1, $answer['solvedCount']);
        self::assertSame([1], $this->ladder->chapterProgress($this->userId('anna'), 8)->puzzles);
    }

    public function testAWonFinalGameOpensTheNextChapter(): void
    {
        $annaId = $this->userId('anna');
        $anna = $this->site->loggedInBrowser('anna');
        $anna->get('/learn/ladder/1');
        $closed = $anna->post('/learn/ladder/1/final');
        self::assertSame('/chess/learn/ladder/1', $closed->header('Location'), 'Not enough done yet.');

        $progress = new ChapterProgress(1);
        for ($slot = 1; $slot <= Ladder::LESSONS_FOR_FINAL; $slot++) {
            $progress = $progress->withLesson($slot);
        }
        for ($position = 1; $position <= Ladder::PUZZLES_FOR_FINAL; $position++) {
            $progress = $progress->withPuzzle($position);
        }
        for ($slot = 1; $slot <= Ladder::TUTOR_GAMES_FOR_FINAL; $slot++) {
            $progress = $progress->withTutorGame($slot);
        }
        $this->ladder->saveProgress($annaId, $progress);

        $anna->get('/learn/ladder/1');
        $started = $anna->post('/learn/ladder/1/final');
        self::assertMatchesRegularExpression('#^/chess/games/\d+$#', $started->header('Location'));
        $gameId = (int) substr($started->header('Location'), strlen('/chess/games/'));

        // The computer resigns: Anna wins, and chapter 2 opens.
        $game = $this->play->gameRepository()->find($gameId);
        self::assertNotNull($game);
        self::assertSame('5+3', $game->timeControl, 'Live, 5+3 (A196).');
        self::assertSame(Ladder::FIRST_FINAL_FEN, $game->startFen, 'Kings and pawns in chapters 1-6 (A196).');
        self::assertSame($annaId, $game->whiteId, 'The learner plays White.');
        $computerId = $game->whiteId === $annaId ? $game->blackId : $game->whiteId;
        $this->play->gameEndings()->resign($gameId, $computerId, time());

        self::assertStringContainsString('You passed this chapter', $anna->get('/learn/ladder/1')->body);
        self::assertSame(200, $anna->get('/learn/ladder/2')->status);
        self::assertStringContainsString('Chapter 2 · 100–200', $anna->get('/learn/ladder')->body, 'The map moves on by itself (A191).');
        self::assertTrue($this->ladder->chapterProgress($annaId, 1)->isPassed());
    }

    public function testTheAdminChangesPuzzlesAndLessons(): void
    {
        $root = $this->site->loggedInBrowser('root', true);
        self::assertSame(200, $root->get('/admin/ladder', ['chapter' => '9'])->status);

        $root->post('/admin/ladder/9/puzzles/5/remove');
        self::assertNull($this->ladder->puzzle(9, 5));

        $root->get('/admin/ladder', ['chapter' => '9']);
        $root->post('/admin/ladder/9/puzzles', ['fen' => 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1', 'moves' => 'e2e4 e7e5', 'rating' => '150']);
        self::assertSame('admin', $this->ladder->puzzle(9, Ladder::PUZZLES_PER_CHAPTER + 1)['source'] ?? '');

        $root->get('/admin/ladder', ['chapter' => '9']);
        $root->post('/admin/ladder/9/repick');
        self::assertNotNull($this->ladder->puzzle(9, 5));
        self::assertCount(Ladder::PUZZLES_PER_CHAPTER, $this->ladder->puzzles(9));

        $root->get('/admin/ladder', ['chapter' => '9']);
        $root->post('/admin/ladder/9/lessons/4', ['pgn' => "[Event \"Knights\"]\n\n1. Nf3 Nf6 *"]);
        self::assertArrayHasKey(4, $this->ladder->lessons(9));
        $root->get('/admin/ladder', ['chapter' => '9']);
        $root->post('/admin/ladder/9/lessons/4/remove');
        self::assertArrayNotHasKey(4, $this->ladder->lessons(9));
        $root->get('/admin/ladder', ['chapter' => '9']);
        $root->post('/admin/ladder/9/lessons/5/trainer', ['piece' => 'rook']);
        self::assertSame('rook', $this->ladder->lessons(9)[5]['trainer']);

        // Players can't reach the admin page.
        self::assertNotSame(200, $this->site->loggedInBrowser('anna')->get('/admin/ladder')->status);
    }

    public function testTheSwitchHidesTheLadder(): void
    {
        (new FeatureSwitches($this->site->settings()))->set(FeatureSwitches::LADDER, false);
        self::assertSame(404, $this->site->loggedInBrowser('anna')->get('/learn/ladder')->status);
    }

    private function userId(string $username): int
    {
        return (int) $this->site->users()->findByUsernameOrEmail($username)?->id;
    }
}
