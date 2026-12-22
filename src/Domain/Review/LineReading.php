<?php

/**************************
 * READ THE ENGINE'S LINE *
 **************************/

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\MoveGenerator;
use PhpChess\Domain\Chess\PieceValues;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Chess\San;

/**
 * Called by AnalysisWriter and Commentary. Reads the engine's expected line
 * after a move: what it wins or loses, and the move that does it, so a comment can say why
 * ("after Bg4, hxg4 wins the bishop: −3"). Delayed captures count too:
 * the whole line (up to 6 plies) is played out.
 */
final class LineReading
{
    /** A material change from this many pawns on is worth naming. */
    public const int NAMED_FROM = 2;

    /*******************************************
     * LINE READING: WHAT A LINE WINS OR LOSES *
     *******************************************/

    /**
     * What the line does to the mover's material:
     *   change    the mover's material difference at the end minus at the start (pawns);
     *   keyPly    the index in the line of the biggest capture by the side that gains, or -1;
     *   keySan    that capture in SAN ("hxg4"), or "";
     *   piece     the captured piece's letter (lower case), or "";
     *   sans      the line in SAN;
     *   mates     true when the line ends in checkmate.
     *
     * @param list<string> $line  UCI moves, the first one from $start (PHPStan strict code check)
     * @return array{change: int, keyPly: int, keySan: string, piece: string, sans: list<string>, mates: bool} (PHPStan strict code check)
     */
    public static function read(Position $start, array $line): array
    {
        $mover = $start->sideToMove;
        $startBalance = self::balance($start, $mover);
        $position = $start;
        $sans = [];
        $captures = [];
        foreach ($line as $index => $uci) {
            $wanted = Move::fromUci($uci);
            $move = $wanted === null ? null : MoveGenerator::findLegal($position, $wanted);
            if ($move === null) {
                break;
            }
            $sans[] = San::of($position, $move);
            $taken = $position->board[$move->to];
            if ($taken !== '') {
                $captures[] = ['index' => $index, 'by' => $position->sideToMove, 'piece' => strtolower($taken), 'san' => $sans[count($sans) - 1]];
            }
            $position = $position->play($move);
        }
        $change = self::balance($position, $mover) - $startBalance;
        $gainer = $change < 0 ? Position::opposite($mover) : $mover;

        // The key capture: the most valuable piece the gaining side takes.
        $key = null;
        foreach ($captures as $capture) {
            if ($capture['by'] === $gainer && ($key === null || PieceValues::VALUES[$capture['piece']] > PieceValues::VALUES[$key['piece']])) {
                $key = $capture;
            }
        }
        $mates = MoveGenerator::isInCheck($position, $position->sideToMove) && MoveGenerator::legalMoves($position) === [];

        return [
            'change' => $change,
            'keyPly' => $key === null || $change === 0 ? -1 : $key['index'],
            'keySan' => $key === null || $change === 0 ? '' : $key['san'],
            'piece' => $key === null || $change === 0 ? '' : $key['piece'],
            'sans' => $sans,
            'mates' => $mates,
        ];
    }

    /**********************************
     * LINE READING: MATERIAL BALANCE *
     **********************************/

    /** The side's material minus the other side's, in pawns. */
    private static function balance(Position $position, string $side): int
    {
        return Detectors::material($position, $side) - Detectors::material($position, Position::opposite($side));
    }
}
