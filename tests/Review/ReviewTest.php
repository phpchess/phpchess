<?php

/************************************************************
 * THE REVIEW'S FACTS, MOMENT CHOICE AND TEXTS, NO DATABASE *
 ************************************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Review;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\Review\AnalysisFacts;
use PhpChess\Domain\Review\Commentary;
use PhpChess\Domain\Review\GameLine;
use PhpChess\Domain\Review\GameReviews;
use PhpChess\Domain\Review\ReviewMoments;
use PHPUnit\Framework\TestCase;

/**
 * The review's facts, moment choice and texts, no database:
 * forged facts from the browser, one moment per episode, at most five
 * moments, found before missed, and no grading words in any text.
 *
 * @phpstan-import-type PlyFacts from AnalysisFacts
 */
final class ReviewTest extends TestCase
{
    /** 1.e4 e5 2.Bc4 Nc6 3.Qh5 Nf6 4.Qxf7#. */
    private const array SCHOLARS_MATE = ['e2e4', 'e7e5', 'f1c4', 'b8c6', 'd1h5', 'g8f6', 'h5f7'];

    /** White has Ra8# all the time and keeps moving the rook to and fro. */
    private const string BACK_RANK = '6k1/5ppp/8/8/8/8/5PPP/R5K1 w - - 0 1';
    private const array BACK_RANK_MOVES = ['a1a2', 'g8h8', 'a2a1', 'h8g8', 'a1a2'];

    // ===== Facts from the browser =====

    public function testForgedFactsAreCleanedOrDropped(): void
    {
        $before = Position::start();
        $move = Move::fromUci('e2e4');
        self::assertNotNull($move);

        // The wrong ply: dropped.
        self::assertNull(AnalysisFacts::clean(['ply' => 3], 0, $before, $move));

        $facts = AnalysisFacts::clean([
            'ply' => 0, 'best' => 'e2e5', 'bestCp' => 50, 'playedCp' => 10,
            'good' => ['d2d4', 'h1h8', 'd2d4', 'g1f3', 'b1c3', 'c2c4'],
            'tags' => ['played:fork', 'played:<script>', 'threat:mate'],
        ], 0, $before, $move);
        self::assertNotNull($facts);
        // An illegal best move: nothing to compare, so no comment can be made.
        self::assertSame('', $facts['best']);
        self::assertSame([], $facts['tags']);

        $facts = AnalysisFacts::clean([
            'ply' => 0, 'best' => 'd2d4', 'bestCp' => 99999999, 'bestMate' => 500, 'playedCp' => 20,
            'good' => ['d2d4', 'h1h8', 'd2d4', 'g1f3', 'b1c3', 'c2c4'],
            'tags' => ['played:fork', 'played:<script>', 'threat:mate', 'threat:mate'],
        ], 0, $before, $move);
        self::assertNotNull($facts);
        self::assertSame(AnalysisFacts::MAX_CENTIPAWNS, $facts['bestCp']);
        self::assertNull($facts['bestMate']);
        self::assertSame(['d2d4', 'g1f3', 'b1c3'], $facts['good']);
        self::assertSame(['played:fork', 'threat:mate'], $facts['tags']);
    }

    public function testAPlayedScoreAboveTheBestIsCappedAtTheBest(): void
    {
        $move = Move::fromUci('a2a3');
        self::assertNotNull($move);
        $facts = AnalysisFacts::clean(['ply' => 0, 'best' => 'e2e4', 'bestCp' => 30, 'playedCp' => 900], 0, Position::start(), $move);
        self::assertNotNull($facts);
        self::assertSame(0, AnalysisFacts::loss($facts));
    }

    // ===== The moments =====

    public function testAFoundMateIsTheMomentAndTheMissedDefenceIsAThreatNote(): void
    {
        $line = new GameLine(Position::START_FEN, self::SCHOLARS_MATE);
        $facts = $this->quietFacts(count(self::SCHOLARS_MATE));
        $facts[5] = $this->facts(5, 'g7g6', 0, 'threat:mate', null, -1);
        $facts[6] = $this->facts(6, 'h5f7', 0, 'played:mate', 1, 1);

        $white = ReviewMoments::pick($line, $facts, Position::WHITE, []);
        self::assertSame([['found', 'mate', 6]], self::summary($white));

        $black = ReviewMoments::pick($line, $facts, Position::BLACK, []);
        self::assertSame([['threat', 'mate_threat', 5]], self::summary($black));
        self::assertSame('h5f7', $black[0]['move']);
    }

    public function testTheSameMissedMateOnFollowingMovesIsOneEpisode(): void
    {
        $line = new GameLine(self::BACK_RANK, self::BACK_RANK_MOVES);
        $facts = $this->quietFacts(count(self::BACK_RANK_MOVES));
        $facts[0] = $this->facts(0, 'a1a8', 0, 'best:mate', 1);
        $facts[2] = $this->facts(2, 'a2a8', 0, 'best:mate', 1);
        $facts[4] = $this->facts(4, 'a1a8', 0, 'best:mate', 1);

        $candidates = ReviewMoments::candidates($line, $facts, Position::WHITE, 0);
        self::assertSame([['missed', 'mate', 0]], self::summary($candidates));
    }

    public function testAQuietGameGetsNoInventedPraise(): void
    {
        $line = new GameLine(Position::START_FEN, ['e2e4', 'e7e5', 'g1f3', 'b8c6']);
        self::assertSame([], ReviewMoments::pick($line, $this->quietFacts(4), Position::WHITE, []));
    }

    public function testLeavingTheBookIsAPlanMoment(): void
    {
        $line = new GameLine(Position::START_FEN, ['e2e4', 'e7e5', 'a2a3']);
        $book = ['' => [['e2e4', 10]], 'e2e4' => [['e7e5', 5]], 'e2e4 e7e5' => [['g1f3', 3]]];
        self::assertSame(2, ReviewMoments::bookExitPly($line, $book));
        self::assertSame([['plan', 'book_exit', 2]], self::summary(ReviewMoments::pick($line, $this->quietFacts(3), Position::WHITE, $book)));
    }

    // ===== The texts =====

    public function testNoReviewTextUsesAGradingWord(): void
    {
        $texts = require __DIR__ . '/../../lang/en.php';
        self::assertIsArray($texts);
        foreach ($texts as $key => $text) {
            if (!is_string($text) || !str_starts_with((string) $key, 'review.')) {
                continue;
            }
            self::assertDoesNotMatchRegularExpression('/blunder|mistake|\bbad\b|\bpoor\b|wrong|error|inaccura|terrible|awful/i', $text, (string) $key);
        }
    }

    public function testTheReviewBoardNamesTheFoundMateWithAGreenArrow(): void
    {
        $line = new GameLine(Position::START_FEN, self::SCHOLARS_MATE);
        $facts = $this->quietFacts(count(self::SCHOLARS_MATE));
        $facts[6] = $this->facts(6, 'h5f7', 0, 'played:mate', 1, 1);
        $commentary = new Commentary(new Translator(__DIR__ . '/../../lang', 'en'));

        $tree = $commentary->reviewTree($line, ReviewMoments::pick($line, $facts, Position::WHITE, []));
        $last = $tree->mainLine()[6];
        $node = $tree->node($last);
        self::assertNotNull($node);
        self::assertStringContainsString('You found the checkmate with Qxf7#', $node->comment);
        self::assertSame(['Gh5f7', 'Gf7'], $node->drawings);
    }

    // ===== Who may =====

    public function testTheDailyLimit(): void
    {
        GameReviews::checkDailyLimit(9, 10);
        GameReviews::checkDailyLimit(500, 0);
        $this->expectException(ActionRefused::class);
        GameReviews::checkDailyLimit(10, 10);
    }

    public function testNobodyAnalysesAGameThatIsNotThere(): void
    {
        $this->expectException(ActionRefused::class);
        GameReviews::checkMayAnalyse(null, 1);
    }

    // ===== Helpers =====

    /**
     * Facts that say nothing: every move was the engine's best.
     *
     * @return list<PlyFacts> (PHPStan strict code check)
     */
    private function quietFacts(int $plies): array
    {
        $facts = [];
        for ($ply = 0; $ply < $plies; $ply++) {
            $facts[] = ['ply' => $ply, 'depth' => 4, 'book' => false, 'best' => '', 'bestCp' => 0, 'bestMate' => null, 'playedCp' => 0, 'playedMate' => null, 'good' => [], 'tags' => [], 'bestLine' => [], 'playedLine' => []];
        }

        return $facts;
    }

    /** @return PlyFacts */
    private function facts(int $ply, string $best, int $playedCp, string $tag, ?int $bestMate = null, ?int $playedMate = null): array
    {
        return ['ply' => $ply, 'depth' => 4, 'book' => false, 'best' => $best, 'bestCp' => 0, 'bestMate' => $bestMate, 'playedCp' => $playedCp, 'playedMate' => $playedMate, 'good' => [], 'tags' => [$tag], 'bestLine' => [], 'playedLine' => []];
    }

    /**
     * @param list<array{ply: int, verdict: string, pattern: string}> $moments (PHPStan strict code check)
     * @return list<array{0: string, 1: string, 2: int}> (PHPStan strict code check)
     */
    private static function summary(array $moments): array
    {
        return array_map(fn (array $moment): array => [$moment['verdict'], $moment['pattern'], $moment['ply']], $moments);
    }
}
