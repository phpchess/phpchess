<?php

/******************************
 * PLAIN FACTS ABOUT ONE MOVE *
 ******************************/

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\MoveGenerator;
use PhpChess\Domain\Chess\PieceValues;
use PhpChess\Domain\Chess\Position;

/**
 * Called by AnalysisWriter. Plain, checkable facts about one move, for the
 * analysis comments. Every fact is counted on the board, never guessed:
 *
 *   develops      a knight or bishop leaves its starting square for the first time;
 *   castles       the king castles;
 *   open_file     a rook moves to a file without pawns (open) or without own pawns (half-open);
 *   check, capture, recapture (takes back on the square the opponent just took on);
 *   attacks       the moved piece now attacks an enemy piece that is unprotected or worth more;
 *   unprotected   the moved piece stands on a square no own piece defends;
 *   defends       the moved piece now defends an own piece that was attacked;
 *   opens_line    moving away opened a line for an own bishop, rook or queen
 *                 (it attacks more squares than before: a discovered attack);
 *   leaves        an own piece is left hanging by this move;
 *   king_pressure the opponent's king: how many of the mover's pieces attack the
 *                 squares around it (the king zone).
 *
 * Each fact is ['kind' => ..., 'squares' => [...]] with the squares to mark.
 */
final class MoveFacts
{
    private const array KING_STEPS = [[1, 0], [1, 1], [0, 1], [-1, 1], [-1, 0], [-1, -1], [0, -1], [1, -1]];

    /** From this many attacked squares around the king, the pressure is worth naming. */
    public const int KING_PRESSURE_FROM = 3;

    /************************************
     * MOVE FACTS: EVERY FACT OF A MOVE *
     ************************************/

    /**
     * Every fact of the move, in the order the comment uses them.
     *
     * @param string $previousUci  the opponent's last move ("" at the start), for "recapture" (PHPStan strict code check)
     * @return list<array{kind: string, squares: list<int>}> (PHPStan strict code check)
     */
    public static function of(Position $before, Move $move, string $previousUci = ''): array
    {
        $after = $before->play($move);
        $mover = $before->sideToMove;
        $piece = $before->board[$move->from];
        $kind = strtolower($piece);
        $facts = [];

        // Development and castling.
        if ($kind === 'k' && abs($move->to - $move->from) === 2) {
            $facts[] = ['kind' => 'castles', 'squares' => [$move->to]];
        } elseif (in_array($kind, ['n', 'b'], true) && self::isStartingSquare($move->from, $piece)) {
            $facts[] = ['kind' => 'develops', 'squares' => [$move->to]];
        }
        if ($kind === 'r' && self::isOpenFileFor($after, $move->to % 8, $mover)) {
            $facts[] = ['kind' => 'open_file', 'squares' => [$move->to]];
        }

        // Captures and checks.
        if ($before->board[$move->to] !== '') {
            $previousTo = strlen($previousUci) >= 4 ? Move::squareNumber(substr($previousUci, 2, 2)) : null;
            $facts[] = ['kind' => $previousTo === $move->to ? 'recapture' : 'capture', 'squares' => [$move->to]];
        }
        if (MoveGenerator::isInCheck($after, $after->sideToMove)) {
            $facts[] = ['kind' => 'check', 'squares' => [$after->kingSquare($after->sideToMove)]];
        }

        // What the moved piece now attacks and defends.
        $attacked = self::newTargets($before, $after, $move);
        if ($attacked !== []) {
            $facts[] = ['kind' => 'attacks', 'squares' => $attacked];
        }
        $defended = self::newlyDefended($before, $after, $move);
        if ($defended !== []) {
            $facts[] = ['kind' => 'defends', 'squares' => $defended];
        }
        $opened = self::openedLines($before, $after, $move);
        if ($opened !== []) {
            $facts[] = ['kind' => 'opens_line', 'squares' => $opened];
        }

        // The moved piece without a defender, and own pieces left hanging.
        if ($kind !== 'k' && $kind !== 'p' && Detectors::attackersOf($after, $move->to, $mover) === []) {
            $facts[] = ['kind' => 'unprotected', 'squares' => [$move->to]];
        }
        $leftHanging = array_values(array_diff(Detectors::hangingPieces($after, $mover), Detectors::hangingPieces($before, $mover), [$move->from]));
        if ($leftHanging !== []) {
            $facts[] = ['kind' => 'leaves', 'squares' => $leftHanging];
        }

        return $facts;
    }

    /**************************************
     * MOVE FACTS: THE ATTACKED KING ZONE *
     **************************************/

    /**
     * The squares around the colour's king that the other side attacks (the king zone).
     *
     * @return list<int> (PHPStan strict code check)
     */
    public static function attackedKingZone(Position $position, string $kingColour): array
    {
        $king = $position->kingSquare($kingColour);
        if ($king < 0) {
            return [];
        }
        $attacked = [];
        foreach (self::KING_STEPS as [$fileStep, $rankStep]) {
            $file = $king % 8 + $fileStep;
            $rank = intdiv($king, 8) + $rankStep;
            if ($file < 0 || $file > 7 || $rank < 0 || $rank > 7) {
                continue;
            }
            $square = $rank * 8 + $file;
            if (Detectors::attackersOf($position, $square, Position::opposite($kingColour)) !== []) {
                $attacked[] = $square;
            }
        }

        return $attacked;
    }

    /****************************
     * MOVE FACTS: AN OPEN FILE *
     ****************************/

    /** True when the file has no pawns of the colour (half-open or open). */
    public static function isOpenFileFor(Position $position, int $file, string $colour): bool
    {
        $ownPawn = $colour === Position::WHITE ? 'P' : 'p';
        for ($rank = 0; $rank < 8; $rank++) {
            if ($position->board[$rank * 8 + $file] === $ownPawn) {
                return false;
            }
        }

        return true;
    }

    /*************************************
     * MOVE FACTS: PIECES UNDER PRESSURE *
     *************************************/

    /**
     * Pieces of the side with more attackers than defenders (pressure on a piece).
     *
     * @return list<int> (PHPStan strict code check)
     */
    public static function piecesUnderPressure(Position $position, string $colour): array
    {
        $squares = [];
        foreach ($position->board as $square => $piece) {
            if ($piece === '' || Position::colourOf($piece) !== $colour || strtolower($piece) === 'k') {
                continue;
            }
            $attackers = count(Detectors::attackersOf($position, $square, Position::opposite($colour)));
            if ($attackers > 0 && $attackers > count(Detectors::attackersOf($position, $square, $colour))) {
                $squares[] = $square;
            }
        }

        return $squares;
    }

    /***********************
     * MOVE FACTS: HELPERS *
     ***********************/

    private static function isStartingSquare(int $square, string $piece): bool
    {
        $homes = ['N' => [1, 6], 'B' => [2, 5], 'n' => [57, 62], 'b' => [58, 61]];

        return in_array($square, $homes[$piece] ?? [], true);
    }

    /**
     * Enemy pieces the moved piece attacks now and did not before: unprotected ones,
     * or worth more than the attacker. The king counts as a check, not here.
     *
     * @return list<int> (PHPStan strict code check)
     */
    private static function newTargets(Position $before, Position $after, Move $move): array
    {
        $mover = $before->sideToMove;
        $ownValue = PieceValues::VALUES[strtolower($after->board[$move->to])];
        $targets = [];
        foreach ($after->board as $square => $victim) {
            if ($victim === '' || Position::colourOf($victim) === $mover || strtolower($victim) === 'k') {
                continue;
            }
            $attackersNow = Detectors::attackersOf($after, $square, $mover);
            if (!in_array($move->to, $attackersNow, true)) {
                continue;
            }
            $wasAttackedByIt = in_array($move->from, Detectors::attackersOf($before, $square, $mover), true);
            $isWorthIt = Detectors::attackersOf($after, $square, Position::opposite($mover)) === []
                || PieceValues::VALUES[strtolower($victim)] > $ownValue;
            if (!$wasAttackedByIt && $isWorthIt) {
                $targets[] = $square;
            }
        }

        return $targets;
    }

    /**
     * Own pieces that were attacked and that the moved piece now defends.
     *
     * @return list<int> (PHPStan strict code check)
     */
    private static function newlyDefended(Position $before, Position $after, Move $move): array
    {
        $mover = $before->sideToMove;
        $squares = [];
        foreach ($after->board as $square => $piece) {
            if ($square === $move->to || $piece === '' || Position::colourOf($piece) !== $mover || strtolower($piece) === 'k') {
                continue;
            }
            $isAttacked = Detectors::attackersOf($after, $square, Position::opposite($mover)) !== [];
            $defendsNow = in_array($move->to, Detectors::attackersOf($after, $square, $mover), true);
            $defendedBefore = in_array($move->from, Detectors::attackersOf($before, $square, $mover), true);
            if ($isAttacked && $defendsNow && !$defendedBefore) {
                $squares[] = $square;
            }
        }

        return $squares;
    }

    /**
     * Own bishops, rooks and queens that attack an enemy piece through the square the moved
     * piece left (a discovered attack). Returns the slider's square and its target.
     *
     * @return list<int> (PHPStan strict code check)
     */
    private static function openedLines(Position $before, Position $after, Move $move): array
    {
        $mover = $before->sideToMove;
        foreach ($after->board as $target => $victim) {
            if ($victim === '' || Position::colourOf($victim) === $mover) {
                continue;
            }
            foreach (Detectors::attackersOf($after, $target, $mover) as $from) {
                $isSlider = in_array(strtolower($after->board[$from]), ['b', 'r', 'q'], true);
                if ($isSlider && $from !== $move->to && !in_array($from, Detectors::attackersOf($before, $target, $mover), true)) {
                    return [$from, $target];
                }
            }
        }

        return [];
    }
}
