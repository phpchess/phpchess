<?php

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
 * The ladder through the pages (Tutor-9, A185-A190): the first fill, the map,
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

        // The first fill: 100 puzzles in every chapter, 3 sample lessons in chapter 1 (A186, A187).
        $counts = $this->ladder->puzzleCounts();
        self::assertCount(Ladder::CHAPTERS, $counts);
        self::assertSame(Ladder::PUZZLES_PER_CHAPTER, $counts[20]);
        self::assertCount(3, $this->ladder->lessons(1));

        // A higher level is shown greyed; its chapters can't be opened.
        self::assertStringContainsString('Not yet open', $anna->get('/learn/ladder', ['level' => '5'])->body);
        self::assertSame(404, $anna->get('/learn/ladder/7')->status);
        self::assertSame(404, $anna->postJson('/learn/ladder/7/puzzles/1/solved')->status);
    }

    public function testLessonsAndPuzzlesAreCounted(): void
    {
        $anna = $this->site->loggedInBrowser('anna');
        $anna->get('/learn/ladder');
        $boardId = $this->ladder->lessons(1)[1];

        $lesson = $anna->get('/learn/ladder/1/lessons/1');
        self::assertSame("/chess/learn/boards/{$boardId}", $lesson->header('Location'));
        self::assertSame(200, $anna->get("/learn/boards/{$boardId}")->status, 'Every member may read a ladder lesson.');

        self::assertStringContainsString('data-solved-url=', $anna->get('/learn/ladder/1/puzzles/1')->body);
        $answer = json_decode($anna->postJson('/learn/ladder/1/puzzles/1/solved')->body, true);
        self::assertIsArray($answer);
        self::assertSame(1, $answer['solvedCount']);

        $progress = $this->ladder->chapterProgress($this->userId('anna'), 1);
        self::assertSame([1], $progress->lessons);
        self::assertSame([1], $progress->puzzles);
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
        $this->ladder->saveProgress($annaId, $progress);

        $anna->get('/learn/ladder/1');
        $started = $anna->post('/learn/ladder/1/final');
        self::assertMatchesRegularExpression('#^/chess/games/\d+$#', $started->header('Location'));
        $gameId = (int) substr($started->header('Location'), strlen('/chess/games/'));

        // The computer resigns: Anna wins, and chapter 2 opens.
        $game = $this->play->gameRepository()->find($gameId);
        self::assertNotNull($game);
        $computerId = $game->whiteId === $annaId ? $game->blackId : $game->whiteId;
        $this->play->games()->resign($gameId, $computerId, time());

        self::assertStringContainsString('You passed this chapter', $anna->get('/learn/ladder/1')->body);
        self::assertSame(200, $anna->get('/learn/ladder/2')->status);
        self::assertTrue($this->ladder->chapterProgress($annaId, 1)->isPassed());
    }

    public function testTheAdminChangesPuzzlesAndLessons(): void
    {
        $root = $this->site->loggedInBrowser('root', true);
        self::assertSame(200, $root->get('/admin/ladder', ['chapter' => '2'])->status);

        $root->post('/admin/ladder/2/puzzles/5/remove');
        self::assertNull($this->ladder->puzzle(2, 5));

        $root->get('/admin/ladder', ['chapter' => '2']);
        $root->post('/admin/ladder/2/puzzles', ['fen' => 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1', 'moves' => 'e2e4 e7e5', 'rating' => '150']);
        self::assertSame('admin', $this->ladder->puzzle(2, Ladder::PUZZLES_PER_CHAPTER + 1)['source'] ?? '');

        $root->get('/admin/ladder', ['chapter' => '2']);
        $root->post('/admin/ladder/2/repick');
        self::assertNotNull($this->ladder->puzzle(2, 5));
        self::assertCount(Ladder::PUZZLES_PER_CHAPTER, $this->ladder->puzzles(2));

        $root->get('/admin/ladder', ['chapter' => '2']);
        $root->post('/admin/ladder/2/lessons/4', ['pgn' => "[Event \"Knights\"]\n\n1. Nf3 Nf6 *"]);
        self::assertArrayHasKey(4, $this->ladder->lessons(2));
        $root->get('/admin/ladder', ['chapter' => '2']);
        $root->post('/admin/ladder/2/lessons/4/remove');
        self::assertArrayNotHasKey(4, $this->ladder->lessons(2));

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
