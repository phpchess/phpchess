<?php

/**********************************************
 * THE LADDER'S TUTOR GAMES THROUGH THE PAGES *
 **********************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Ladder;

use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\Play\Game;
use PhpChess\Infra\Ladder\LadderRepository;
use PhpChess\Infra\Review\GameAnalysisRepository;
use PhpChess\Kernel\PlayParts;
use PhpChess\Tests\Support\InstalledSite;
use PhpChess\Tests\Support\TestBrowser;
use PHPUnit\Framework\TestCase;

/**
 * The ladder's tutor games through the pages: starting
 * one, the panel on the game page, the tutor answering at once, the
 * take-back, the tutor resigning, and the dot counting once the game is
 * finished and reviewed.
 */
final class TutorGamesPagesTest extends TestCase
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
        $this->site->createUser('bert');
    }

    protected function tearDown(): void
    {
        if (isset($this->site)) {
            $this->site->remove();
        }
    }

    public function testATutorGameStartsWithThePanelAndNoClock(): void
    {
        $annaId = $this->userId('anna');
        [$anna, $gameId] = $this->startTutorGame(1);

        $game = $this->play->gameRepository()->find($gameId);
        self::assertNotNull($game);
        self::assertSame(Ladder::tutorStartFen(1), $game->startFen, 'Kings and pawns in chapter 1 (A200).');
        self::assertSame($annaId, $game->whiteId, 'The student plays White.');
        self::assertFalse($game->isTimed(), 'No clock (A197).');
        self::assertFalse($game->isRated);
        self::assertSame(['game_id' => $gameId, 'user_id' => $annaId, 'chapter' => 1, 'slot' => 1], $this->ladder->tutorGame($gameId));

        $page = $anna->get('/games/' . $gameId)->body;
        self::assertStringContainsString('data-tutor=', $page);
        self::assertStringContainsString('id="tutor-panel"', $page);
        self::assertStringContainsString('tutor-opponent.js', $page);
        self::assertStringNotContainsString('computer-opponent.js', $page);
        self::assertStringContainsString('today we look for a loose piece to take', $page, 'The theme is announced (A188).');

        // Starting the same dot again opens the running game.
        self::assertSame('/chess/games/' . $gameId, $anna->post('/learn/ladder/1/tutor/1')->header('Location'));
        // Someone else never sees the panel.
        $bert = $this->site->loggedInBrowser('bert');
        self::assertStringNotContainsString('data-tutor=', $bert->get('/games/' . $gameId)->body);
    }

    public function testTheTutorAnswersAtOnceAndAMoveCanBeTakenBack(): void
    {
        [$anna, $gameId] = $this->startTutorGame(1);

        self::assertSame(200, $anna->postJson('/games/' . $gameId . '/move', ['ply' => '0', 'move' => 'd2d4'])->status);
        self::assertSame(200, $anna->postJson('/games/' . $gameId . '/computer-move', ['ply' => '1', 'move' => 'd7d5'])->status);
        self::assertSame(2, $this->play->gameRepository()->find($gameId)?->ply, 'Played at once, not held (A197).');

        // "Try that move again".
        $anna->postJson('/games/' . $gameId . '/move', ['ply' => '2', 'move' => 'a2a3']);
        self::assertSame(200, $anna->postJson('/games/' . $gameId . '/tutor/take-back', ['ply' => '3'])->status);
        $game = $this->play->gameRepository()->find($gameId);
        self::assertNotNull($game);
        self::assertSame(2, $game->ply);
        self::assertSame('d7d5', $this->play->gameRepository()->moves($gameId)[1]['uci']);
        self::assertSame($game->currentFen, $this->play->gameRepository()->moves($gameId)[1]['fen_after']);

        // Only the student's own last move goes back, and only in a tutor game.
        self::assertSame(409, $anna->postJson('/games/' . $gameId . '/tutor/take-back', ['ply' => '2'])->status);
        $other = $this->play->computerGames()->start($this->userId('anna'), $this->play->computerGames()->allPlayers()[0]->id, 'w', time());
        self::assertSame(404, $anna->postJson('/games/' . $other . '/tutor/take-back', ['ply' => '0'])->status);
    }

    public function testTheDotCountsOnceTheGameIsFinishedAndReviewed(): void
    {
        $annaId = $this->userId('anna');
        [$anna, $gameId] = $this->startTutorGame(1);

        // The tutor resigns: Anna wins.
        self::assertSame(200, $anna->postJson('/games/' . $gameId . '/tutor/end', ['outcome' => 'resign'])->status);
        $game = $this->play->gameRepository()->find($gameId);
        self::assertSame(Game::RESULT_WHITE_WON, $game?->result);

        $anna->get('/learn/ladder/1');
        self::assertSame([], $this->ladder->chapterProgress($annaId, 1)->tutorGames, 'Not before the review is written.');

        $analyses = new GameAnalysisRepository($this->site->database);
        $analyses->create($annaId, $gameId);
        $analysis = $analyses->find($annaId, $gameId);
        self::assertNotNull($analysis);
        $analyses->setReviewBoard($analysis['id'], 1);

        $anna->get('/learn/ladder/1');
        self::assertSame([1], $this->ladder->chapterProgress($annaId, 1)->tutorGames);
        self::assertStringContainsString('Play tutor game 2', $anna->get('/learn/ladder/1')->body);
    }

    /**
     * Anna opens the chapter and starts tutor game 1.
     *
     * @return array{0: TestBrowser, 1: int} (PHPStan strict code check)
     */
    private function startTutorGame(int $chapter): array
    {
        $anna = $this->site->loggedInBrowser('anna');
        $anna->get('/learn/ladder/' . $chapter);
        $started = $anna->post('/learn/ladder/' . $chapter . '/tutor/1');
        self::assertMatchesRegularExpression('#^/chess/games/\d+$#', $started->header('Location'));

        return [$anna, (int) substr($started->header('Location'), strlen('/chess/games/'))];
    }

    private function userId(string $username): int
    {
        return (int) $this->site->users()->findByUsernameOrEmail($username)?->id;
    }
}
