<?php

/**********************************
 * THE REVIEW'S PATTERN DETECTORS *
 **********************************/

declare(strict_types=1);

namespace PhpChess\Tests\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Review\Detectors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The review's pattern detectors: every case of the
 * shared fixture (fixtures/patterns.json), at least two for and two
 * against each pattern. The browser's detectors run the same cases
 * (tests/js/review-detectors.test.mjs). No database.
 */
final class DetectorsTest extends TestCase
{
    /**
     * The fixture's cases, each field read as text (expected as true/false).
     *
     * @return array<string, array{0: array{name: string, fen: string, kind: string, move: string, square: string, colour: string, expected: bool}}> (PHPStan strict code check)
     */
    public static function cases(): array
    {
        $fixture = json_decode((string) file_get_contents(__DIR__ . '/fixtures/patterns.json'), true);
        $rawCases = is_array($fixture) && is_array($fixture['cases'] ?? null) ? $fixture['cases'] : [];
        $cases = [];
        foreach ($rawCases as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $text = fn (string $field): string => is_string($raw[$field] ?? null) ? $raw[$field] : '';
            $case = [
                'name' => $text('name'), 'fen' => $text('fen'), 'kind' => $text('kind'), 'move' => $text('move'),
                'square' => $text('square'), 'colour' => $text('colour'), 'expected' => ($raw['expected'] ?? null) === true,
            ];
            $cases[$case['name']] = [$case];
        }

        return $cases;
    }

    /** @param array{name: string, fen: string, kind: string, move: string, square: string, colour: string, expected: bool} $case (PHPStan strict code check) */
    #[DataProvider('cases')]
    public function testFixtureCase(array $case): void
    {
        $position = Position::fromFen($case['fen']);
        $found = match ($case['kind']) {
            'hanging' => Detectors::isHanging($position, Move::squareNumber($case['square']) ?? -1),
            'mate_threat' => Detectors::mateThreat($position, $case['colour']) !== null,
            default => $this->moveShows($position, $case['move'], $case['kind']),
        };

        self::assertSame($case['expected'], $found, $case['name']);
    }

    public function testEveryPatternHasTwoCasesForAndTwoAgainst(): void
    {
        $counts = [];
        foreach (self::cases() as [$case]) {
            $key = $case['kind'] . ($case['expected'] ? ':for' : ':against');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        foreach (['fork', 'pin', 'skewer', 'wins_hanging', 'hanging', 'mate', 'mate_threat'] as $kind) {
            self::assertGreaterThanOrEqual(2, $counts[$kind . ':for'] ?? 0, $kind);
            self::assertGreaterThanOrEqual(2, $counts[$kind . ':against'] ?? 0, $kind);
        }
    }

    public function testMaterialAndEndgame(): void
    {
        $start = Position::start();
        self::assertSame(39, Detectors::material($start, Position::WHITE));
        self::assertFalse(Detectors::isEndgame($start));
        self::assertTrue(Detectors::isEndgame(Position::fromFen('4k3/pppp4/8/8/8/8/PPPP4/R3K3 w - - 0 1')));
    }

    private function moveShows(Position $position, string $uci, string $kind): bool
    {
        $move = Move::fromUci($uci);
        self::assertNotNull($move);
        foreach (Detectors::patternsOf($position, $move) as $pattern) {
            if ($pattern['kind'] === $kind) {
                return true;
            }
        }

        return false;
    }
}
