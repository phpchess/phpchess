<?php

/************************************
 * THE DEEPER ANALYSIS, NO DATABASE *
 ************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Language\Translator;
use PhpChess\Domain\Review\AnalysisFacts;
use PhpChess\Domain\Review\AnalysisWriter;
use PhpChess\Domain\Review\GameLine;
use PhpChess\Domain\Review\GameReviews;
use PhpChess\Domain\Review\LineReading;
use PhpChess\Domain\Review\MoveFacts;
use PhpChess\Domain\Review\ReviewMoments;
use PHPUnit\Framework\TestCase;

/**
 * The deeper analysis, no database: reading the engine's
 * lines, no praise on a move that loses material, plain move facts, the
 * balance in words, the second pass and the turning points of the review.
 *
 * @phpstan-import-type PlyFacts from AnalysisFacts
 */
final class AnalysisTest extends TestCase
{
    /**
     * The user's game (2026-11-29) up to 6...Bg4??: 1.d4 d6 2.e4 a5 3.Nf3 c6 4.Nc3 Bg4
     * 5.h3 Bh5 6.Bf4 Bg4. The bishop pins the knight, but h3xg4 simply takes it.
     */
    private const array HANGING_BISHOP_GAME = ['d2d4', 'd7d6', 'e2e4', 'a7a5', 'g1f3', 'c7c6', 'b1c3', 'c8g4', 'h2h3', 'g4h5', 'c1f4', 'h5g4'];

    private function writer(): AnalysisWriter
    {
        return new AnalysisWriter(new Translator(__DIR__ . '/../../lang', 'en'));
    }

    // ===== Lines =====

    public function testALineNamesTheCaptureThatWinsMaterial(): void
    {
        $line = new GameLine(Position::START_FEN, self::HANGING_BISHOP_GAME);
        $reading = LineReading::read($line->positions[11], ['h5g4', 'h3g4', 'e7e5']);

        self::assertSame(-3, $reading['change']);
        self::assertSame('hxg4', $reading['keySan']);
        self::assertSame('b', $reading['piece']);
        self::assertSame(['Bg4', 'hxg4', 'e5'], $reading['sans']);
    }

    public function testADelayedCaptureCountsToo(): void
    {
        // White's queen takes on d5 only on the third move of the line.
        $start = Position::fromFen('4k3/8/8/3n4/8/8/3Q4/4K3 w - - 0 1');
        $reading = LineReading::read($start, ['e1f1', 'e8f8', 'd2d5']);

        self::assertSame(3, $reading['change']);
        self::assertSame('Qxd5', $reading['keySan']);
    }

    // ===== No praise on a losing move =====

    public function testTheHangingBishopIsExplainedNotPraised(): void
    {
        $line = new GameLine(Position::START_FEN, self::HANGING_BISHOP_GAME);
        $fact = $this->fact(11, 'd8b6', -20, -330, ['played:pin'], ['h5g4', 'h3g4', 'e7e5'], ['d8b6', 'a1b1']);

        $note = $this->writer()->note($line, 11, $fact);

        self::assertStringNotContainsString('A pin', $note['comment']);
        self::assertStringContainsString('After Bg4, hxg4 wins the bishop (−3).', $note['comment']);
        self::assertStringContainsString('Qb6 was also possible here.', $note['comment']);
        self::assertSame([4], $note['symbols']);
        self::assertContains('Rh3g4', $note['drawings']);
        self::assertContains('Yd8b6', $note['drawings']);
    }

    public function testAGoodMoveGetsItsFactsAndThePatternFound(): void
    {
        // 4...Bg4 itself was fine: it pins the knight and develops the bishop.
        $line = new GameLine(Position::START_FEN, self::HANGING_BISHOP_GAME);
        $fact = $this->fact(7, 'c8g4', 0, 0, ['played:pin'], ['c8g4'], ['c8g4']);

        $note = $this->writer()->note($line, 7, $fact);

        self::assertStringContainsString('A pin.', $note['comment']);
        self::assertStringContainsString('Develops the bishop.', $note['comment']);
    }

    // ===== Plain facts =====

    public function testMoveFacts(): void
    {
        $kinds = fn (string $fen, string $uci, string $previous = ''): array => array_column(MoveFacts::of(Position::fromFen($fen), $this->move($uci), $previous), 'kind');

        self::assertContains('develops', $kinds(Position::START_FEN, 'g1f3'));
        self::assertContains('castles', $kinds('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1', 'e1g1'));
        // A knight on a square no own piece defends (P8).
        $knight = $kinds('4k3/8/8/8/K7/8/8/1N5r w - - 0 1', 'b1d2');
        self::assertContains('unprotected', $knight);
        // Moving the knight away opens the rook's line to the queen (a discovered attack).
        self::assertContains('opens_line', $kinds('3q2k1/8/8/8/8/8/3N4/3RK3 w - - 0 1', 'd2b3'));
        self::assertContains('recapture', $kinds('4k3/8/8/3p4/4P3/8/8/4K3 w - - 0 1', 'e4d5', 'c6d5'));
    }

    public function testKingPressureCountsTheAttackedSquaresAroundTheKing(): void
    {
        $position = Position::fromFen('6k1/5ppp/8/8/8/8/8/R3R1K1 w - - 0 1');
        self::assertCount(0, MoveFacts::attackedKingZone($position, Position::BLACK));
        $withQueen = Position::fromFen('6k1/5ppp/8/6Q1/8/8/8/4R1K1 w - - 0 1');
        self::assertGreaterThan(0, count(MoveFacts::attackedKingZone($withQueen, Position::BLACK)));
    }

    // ===== The balance in words =====

    public function testTheBalanceInWords(): void
    {
        self::assertSame('level', AnalysisWriter::balanceOf(['cp' => 20, 'mate' => null]));
        self::assertSame('white_clearly_better', AnalysisWriter::balanceOf(['cp' => 200, 'mate' => null]));
        self::assertSame('black_winning', AnalysisWriter::balanceOf(['cp' => -900, 'mate' => null]));
        self::assertSame('black_mates', AnalysisWriter::balanceOf(['cp' => 0, 'mate' => -2]));
        // Black's move with +150 for Black is -150 from White's side.
        self::assertSame(['cp' => -150, 'mate' => null], AnalysisWriter::scoreAfter(['playedCp' => 150, 'playedMate' => null], Position::BLACK));
    }

    // ===== The second pass =====

    public function testTheSecondPassTakesTheBiggestSwingsAndMates(): void
    {
        $facts = [
            $this->fact(0, 'e2e4', 0, 0, [], [], []),
            $this->fact(1, 'e7e5', 0, -150, [], [], []),
            $this->fact(2, 'd1h5', 0, -500, [], [], []),
            $this->fact(3, 'a7a6', 0, -20, [], [], []),
        ];
        self::assertSame([2, 1], GameReviews::pliesToRefine($facts));
        self::assertSame(6, GameReviews::refineDepth(4));
        self::assertSame(GameReviews::MAX_REFINE_DEPTH, GameReviews::refineDepth(7));
        self::assertTrue(GameReviews::isFromBeforeLines([['ply' => 0, 'book' => true]]));
        self::assertFalse(GameReviews::isFromBeforeLines($facts));
    }

    // ===== Turning points in the review =====

    public function testTheBiggestLossIsAReviewMoment(): void
    {
        $line = new GameLine(Position::START_FEN, self::HANGING_BISHOP_GAME);
        $facts = [];
        foreach (self::HANGING_BISHOP_GAME as $ply => $uci) {
            $facts[] = $this->fact($ply, $uci, 0, 0, [], [$uci], [$uci]);
        }
        $facts[11] = $this->fact(11, 'd8b6', -20, -330, ['played:pin'], ['h5g4', 'h3g4', 'e7e5'], ['d8b6']);

        $moments = ReviewMoments::pick($line, $facts, Position::BLACK, []);

        // The bishop left without a defender is the turning point (S: safety), explained by its line.
        self::assertContains(['safety', 11], array_map(fn (array $moment): array => [$moment['verdict'], $moment['ply']], $moments));
    }

    // ===== Helpers =====

    private function move(string $uci): Move
    {
        $move = Move::fromUci($uci);
        self::assertNotNull($move);

        return $move;
    }

    /**
     * @param list<string> $tags (PHPStan strict code check)
     * @param list<string> $playedLine (PHPStan strict code check)
     * @param list<string> $bestLine (PHPStan strict code check)
     * @return PlyFacts
     */
    private function fact(int $ply, string $best, int $bestCp, int $playedCp, array $tags, array $playedLine, array $bestLine): array
    {
        return [
            'ply' => $ply, 'depth' => 4, 'book' => false, 'best' => $best, 'bestCp' => $bestCp, 'bestMate' => null,
            'playedCp' => $playedCp, 'playedMate' => null, 'good' => [], 'tags' => $tags, 'bestLine' => $bestLine, 'playedLine' => $playedLine,
        ];
    }
}
