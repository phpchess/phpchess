<?php

/**********************************************
 * GAME ANALYSIS AND REVIEW THROUGH THE PAGES *
 **********************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Review;

use PhpChess\Domain\Review\GameReviews;
use PhpChess\Kernel\PlayParts;
use PhpChess\Tests\Support\InstalledSite;
use PHPUnit\Framework\TestCase;

/**
 * Game analysis and review through the pages:
 * only the players, only after the game, made once, the daily limit,
 * and facts for someone else's game refused.
 */
final class ReviewPagesTest extends TestCase
{
    private InstalledSite $site;
    private PlayParts $play;

    protected function setUp(): void
    {
        $this->site = new InstalledSite($this);
        $this->play = new PlayParts($this->site->database, $this->site->settings());
        $this->site->createUser('anna');
        $this->site->createUser('ben');
        $this->site->createUser('cleo');
    }

    protected function tearDown(): void
    {
        if (isset($this->site)) {
            $this->site->remove();
        }
    }

    public function testNothingDuringPlayAndOnlyForThePlayers(): void
    {
        $gameId = $this->playShortGame(false);
        $anna = $this->site->loggedInBrowser('anna');
        $anna->get("/games/{$gameId}");
        $running = $anna->post("/games/{$gameId}/review/start", ['mode' => 'review']);
        self::assertSame("/chess/games/{$gameId}", $running->header('Location'));

        $this->play->gameEndings()->resign($gameId, $this->userId('ben'), time());
        $cleo = $this->site->loggedInBrowser('cleo');
        $cleo->get('/play');
        $outsider = $cleo->post("/games/{$gameId}/review/start", ['mode' => 'review']);
        self::assertSame("/chess/games/{$gameId}", $outsider->header('Location'));
        self::assertSame(404, $cleo->get("/games/{$gameId}/review")->status);
        self::assertSame(404, $cleo->postJson("/games/{$gameId}/review/facts", ['facts' => '[]'])->status);
    }

    public function testAReviewIsMadeOnceAndOpenedAfterwards(): void
    {
        $gameId = $this->playShortGame(true);
        $anna = $this->site->loggedInBrowser('anna');
        $anna->get("/games/{$gameId}");

        $start = $anna->post("/games/{$gameId}/review/start", ['mode' => 'review']);
        self::assertSame("/chess/games/{$gameId}/review?mode=review", $start->header('Location'));
        self::assertStringContainsString('data-moves=', $anna->get("/games/{$gameId}/review", ['mode' => 'review'])->body);

        // The browser's facts: both moves were book moves. A forged third ply is dropped.
        $facts = json_encode([['ply' => 0, 'book' => true], ['ply' => 1, 'book' => true], ['ply' => 2, 'book' => true]]);
        $answer = json_decode($anna->postJson("/games/{$gameId}/review/facts", ['facts' => (string) $facts, 'mode' => 'review', 'final' => '1'])->body, true);
        self::assertIsArray($answer);
        self::assertSame(2, $answer['pliesDone']);
        self::assertIsString($answer['boardUrl']);
        // The review has its own screen on the shared replay.
        self::assertSame("/chess/games/{$gameId}/review/screen", $answer['boardUrl']);
        $screen = $anna->get("/games/{$gameId}/review/screen")->body;
        self::assertStringContainsString('data-positions=', $screen);
        self::assertStringContainsString('data-replay="play"', $screen, 'The seven replay controls (A179).');
        self::assertStringContainsString('/assets/faces/computer/tutors/tutor4/', $screen, 'The default tutor is tutor 4 (A182).');
        self::assertSame(404, $this->site->loggedInBrowser('cleo')->get("/games/{$gameId}/review/screen")->status, 'Only the player sees their review.');

        // Asking again opens the same review; nothing runs again.
        $again = $anna->post("/games/{$gameId}/review/start", ['mode' => 'review']);
        self::assertSame($answer['boardUrl'], $again->header('Location'));
        $analysis = $anna->post("/games/{$gameId}/review/start", ['mode' => 'analysis']);
        self::assertStringStartsWith('/chess/learn/boards/', (string) $analysis->header('Location'));
        self::assertNotSame($answer['boardUrl'], $analysis->header('Location'));
    }

    public function testTheDailyLimitCountsNewAnalysesOnly(): void
    {
        $this->site->settings()->set(GameReviews::DAILY_LIMIT_SETTING, 1);
        $first = $this->playShortGame(true);
        $second = $this->playShortGame(true);
        $ben = $this->site->loggedInBrowser('ben');
        $ben->get("/games/{$first}");

        self::assertSame("/chess/games/{$first}/review?mode=analysis", $ben->post("/games/{$first}/review/start", ['mode' => 'analysis'])->header('Location'));
        // The same game again is not new.
        self::assertStringEndsWith("/games/{$first}/review?mode=analysis", (string) $ben->post("/games/{$first}/review/start", ['mode' => 'analysis'])->header('Location'));
        // A second game is over the limit.
        self::assertSame("/chess/games/{$second}", $ben->post("/games/{$second}/review/start", ['mode' => 'analysis'])->header('Location'));
    }

    // ===== Helpers =====

    /** Anna (White) against Ben: 1.e4 e5, then Ben resigns when $finish is true. */
    private function playShortGame(bool $finish): int
    {
        $anna = $this->userId('anna');
        $ben = $this->userId('ben');
        $gameId = $this->play->games()->start($anna, $ben, 3, true, '', time());
        $this->play->games()->move($gameId, $anna, 0, 'e2e4', time());
        $this->play->games()->move($gameId, $ben, 1, 'e7e5', time());
        if ($finish) {
            $this->play->gameEndings()->resign($gameId, $ben, time());
        }

        return $gameId;
    }

    private function userId(string $username): int
    {
        return (int) $this->site->users()->findByUsernameOrEmail($username)?->id;
    }
}
