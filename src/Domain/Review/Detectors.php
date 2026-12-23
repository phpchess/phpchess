<?php

/*************************
 * THE PATTERN DETECTORS *
 *************************/

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\MoveGenerator;
use PhpChess\Domain\Chess\PieceValues;
use PhpChess\Domain\Chess\Position;

/**
 * Called by ReviewMoments, AnalysisWriter, MoveFacts and LineReading. The
 * game review's pattern detectors.
 *
 * Only proven, deterministic patterns, each with one clear rule:
 *   hanging piece: attacked, and either not defended or attacked by a cheaper piece;
 *   fork:          one piece attacks two or more targets, each the king, undefended,
 *                  or worth more than the attacker; the forking piece is not itself hanging;
 *   pin:           a bishop, rook or queen attacks a piece that stands in front of
 *                  the king (absolute) or of a more valuable piece (relative);
 *   skewer:        the same line, but the front piece is the king or the more valuable one;
 *   mate:          the move gives checkmate;
 *   mate threat:   if the same side could move again, it would have mate in one;
 *   material:      the piece values added up (PieceValues).
 *
 * The browser's worker (public/assets/js/review/detectors.js) uses the same
 * rules to find candidates fast; this class checks every claim before a
 * comment is written. Both are tested on the same positions
 * (tests/Review/fixtures/patterns.json).
 */
final class Detectors
{
    /** A value higher than any piece, used when the king is a target. */
    private const int KING_WEIGHT = 100;

    private const array KNIGHT_STEPS = [[1, 2], [2, 1], [2, -1], [1, -2], [-1, -2], [-2, -1], [-2, 1], [-1, 2]];
    private const array KING_STEPS = [[1, 0], [1, 1], [0, 1], [-1, 1], [-1, 0], [-1, -1], [0, -1], [1, -1]];
    private const array STRAIGHT = [[1, 0], [-1, 0], [0, 1], [0, -1]];
    private const array DIAGONAL = [[1, 1], [1, -1], [-1, 1], [-1, -1]];

    /***********************************
     * DETECTORS: MATERIAL OF ONE SIDE *
     ***********************************/

    /** The material of one side, in pawns. */
    public static function material(Position $position, string $colour): int
    {
        $total = 0;
        foreach ($position->board as $piece) {
            if ($piece !== '' && Position::colourOf($piece) === $colour) {
                $total += PieceValues::VALUES[strtolower($piece)];
            }
        }

        return $total;
    }

    /********************************
     * DETECTORS: IS IT THE ENDGAME *
     ********************************/

    /** True when neither side has a queen, or both have 13 or less (the endgame). */
    public static function isEndgame(Position $position): bool
    {
        $hasQueen = in_array('Q', $position->board, true) || in_array('q', $position->board, true);

        return !$hasQueen || (self::material($position, Position::WHITE) <= 13 && self::material($position, Position::BLACK) <= 13);
    }

    /************************************
     * DETECTORS: ATTACKERS OF A SQUARE *
     ************************************/

    /**
     * The squares of the given colour's pieces that attack the square (pins are
     * ignored: a pinned piece still "attacks", as players count it).
     *
     * @return list<int> (PHPStan strict code check)
     */
    public static function attackersOf(Position $position, int $square, string $colour): array
    {
        $board = $position->board;
        $isWhite = $colour === Position::WHITE;
        $file = $square % 8;
        $rank = intdiv($square, 8);
        $found = [];

        // Pawns attack diagonally forward: look one rank behind the square.
        foreach ([-1, 1] as $fileStep) {
            $from = Move::squareAt($file + $fileStep, $isWhite ? $rank - 1 : $rank + 1);
            if ($from !== null && $board[$from] === ($isWhite ? 'P' : 'p')) {
                $found[] = $from;
            }
        }
        foreach ([[self::KNIGHT_STEPS, 'n'], [self::KING_STEPS, 'k']] as [$steps, $kind]) {
            foreach ($steps as [$fileStep, $rankStep]) {
                $from = Move::squareAt($file + $fileStep, $rank + $rankStep);
                if ($from !== null && $board[$from] === ($isWhite ? strtoupper($kind) : $kind)) {
                    $found[] = $from;
                }
            }
        }
        // Sliding pieces: the first piece on each line.
        foreach ([[self::STRAIGHT, ['r', 'q']], [self::DIAGONAL, ['b', 'q']]] as [$directions, $kinds]) {
            foreach ($directions as [$fileStep, $rankStep]) {
                $from = self::firstPieceOnLine($board, $file, $rank, $fileStep, $rankStep);
                if ($from !== null && Position::colourOf($board[$from]) === $colour && in_array(strtolower($board[$from]), $kinds, true)) {
                    $found[] = $from;
                }
            }
        }

        return $found;
    }

    /*********************************
     * DETECTORS: IS A PIECE HANGING *
     *********************************/

    /**
     * True when the piece on the square is hanging: the other side attacks it,
     * and it is either not defended or attacked by a cheaper piece. Kings never hang.
     */
    public static function isHanging(Position $position, int $square): bool
    {
        $piece = $position->board[$square];
        if ($piece === '' || strtolower($piece) === 'k') {
            return false;
        }
        $owner = Position::colourOf($piece);
        $attackers = self::attackersOf($position, $square, Position::opposite($owner));
        if ($attackers === []) {
            return false;
        }
        if (self::attackersOf($position, $square, $owner) === []) {
            return true;
        }
        foreach ($attackers as $from) {
            if (PieceValues::VALUES[strtolower($position->board[$from])] < PieceValues::VALUES[strtolower($piece)]) {
                return true;
            }
        }

        return false;
    }

    /**********************************
     * DETECTORS: EVERY HANGING PIECE *
     **********************************/

    /**
     * The squares of the given colour's hanging pieces.
     *
     * @return list<int> (PHPStan strict code check)
     */
    public static function hangingPieces(Position $position, string $colour): array
    {
        $squares = [];
        foreach ($position->board as $square => $piece) {
            if ($piece !== '' && Position::colourOf($piece) === $colour && self::isHanging($position, $square)) {
                $squares[] = $square;
            }
        }

        return $squares;
    }

    /***************************
     * DETECTORS: FORK TARGETS *
     ***************************/

    /**
     * The targets of a fork by the piece that just moved to $square, or [] when it is no fork.
     *
     * @return list<int> (PHPStan strict code check)
     */
    public static function forkTargets(Position $after, int $square): array
    {
        $piece = $after->board[$square];
        if ($piece === '' || self::isHanging($after, $square)) {
            return [];
        }
        $owner = Position::colourOf($piece);
        $ownValue = PieceValues::VALUES[strtolower($piece)];
        $targets = [];
        foreach (self::squaresAttackedBy($after, $square) as $target) {
            $victim = $after->board[$target];
            if ($victim === '' || Position::colourOf($victim) === $owner) {
                continue;
            }
            $isKing = strtolower($victim) === 'k';
            $isUndefended = self::attackersOf($after, $target, Position::opposite($owner)) === [];
            if ($isKing || $isUndefended || PieceValues::VALUES[strtolower($victim)] > $ownValue) {
                $targets[] = $target;
            }
        }

        return count($targets) >= 2 ? $targets : [];
    }

    /*******************************
     * DETECTORS: PINS AND SKEWERS *
     *******************************/

    /**
     * Pins and skewers by the sliding piece on $square, as
     * ['kind' => 'pin'|'skewer', 'front' => square, 'back' => square].
     *
     * @return list<array{kind: string, front: int, back: int}> (PHPStan strict code check)
     */
    public static function linePatterns(Position $after, int $square): array
    {
        $piece = $after->board[$square];
        $kind = strtolower($piece);
        $directions = match ($kind) {
            'b' => self::DIAGONAL,
            'r' => self::STRAIGHT,
            'q' => array_merge(self::STRAIGHT, self::DIAGONAL),
            default => [],
        };
        $owner = $piece === '' ? '' : Position::colourOf($piece);
        $found = [];
        foreach ($directions as [$fileStep, $rankStep]) {
            $file = $square % 8;
            $rank = intdiv($square, 8);
            $front = self::firstPieceOnLine($after->board, $file, $rank, $fileStep, $rankStep);
            if ($front === null || Position::colourOf($after->board[$front]) === $owner) {
                continue;
            }
            $back = self::firstPieceOnLine($after->board, $front % 8, intdiv($front, 8), $fileStep, $rankStep);
            if ($back === null || Position::colourOf($after->board[$back]) === $owner) {
                continue;
            }
            $frontWeight = self::weight($after->board[$front]);
            $backWeight = self::weight($after->board[$back]);
            // Only worth naming when the piece behind is worth more than the attacker or undefended.
            $backMatters = $backWeight > PieceValues::VALUES[$kind] || self::attackersOf($after, $back, Position::opposite($owner)) === [];
            if ($backWeight > $frontWeight && $backMatters) {
                $found[] = ['kind' => 'pin', 'front' => $front, 'back' => $back];
            } elseif ($frontWeight > $backWeight && $frontWeight > PieceValues::VALUES[$kind]) {
                $found[] = ['kind' => 'skewer', 'front' => $front, 'back' => $back];
            }
        }

        return $found;
    }

    /*********************************
     * DETECTORS: DOES THE MOVE MATE *
     *********************************/

    /** True when the move gives checkmate. */
    public static function givesMate(Position $before, Move $move): bool
    {
        $after = $before->play($move);

        return MoveGenerator::isInCheck($after, $after->sideToMove) && MoveGenerator::legalMoves($after) === [];
    }

    /****************************
     * DETECTORS: A MATE THREAT *
     ****************************/

    /**
     * The move that would mate if $colour could move again in this position,
     * or null. A side in check has no "second move", so then null too.
     */
    public static function mateThreat(Position $position, string $colour): ?Move
    {
        if (MoveGenerator::isInCheck($position, Position::opposite($colour))) {
            return null;
        }
        $turned = new Position($position->board, $colour, $position->castling, null, $position->halfmoveClock, $position->fullmoveNumber);
        foreach (MoveGenerator::legalMoves($turned) as $move) {
            $after = $turned->play($move);
            if (MoveGenerator::isInCheck($after, $after->sideToMove) && MoveGenerator::legalMoves($after) === []) {
                return $move;
            }
        }

        return null;
    }

    /**************************************
     * DETECTORS: EVERY PATTERN OF A MOVE *
     **************************************/

    /**
     * Every pattern the move shows, as a list of ['kind' => ..., 'squares' => [...]].
     * Kinds: mate, fork, pin, skewer, check, capture, wins_hanging (it takes a hanging piece).
     *
     * @return list<array{kind: string, squares: list<int>}> (PHPStan strict code check)
     */
    public static function patternsOf(Position $before, Move $move): array
    {
        $after = $before->play($move);
        $found = [];
        $target = $before->board[$move->to];
        if (self::givesMate($before, $move)) {
            $found[] = ['kind' => 'mate', 'squares' => [$move->to]];
        }
        $forkTargets = self::forkTargets($after, $move->to);
        if ($forkTargets !== []) {
            $found[] = ['kind' => 'fork', 'squares' => $forkTargets];
        }
        foreach (self::linePatterns($after, $move->to) as $line) {
            $found[] = ['kind' => $line['kind'], 'squares' => [$line['front'], $line['back']]];
        }
        if ($target !== '' && self::isHanging($before, $move->to)) {
            $found[] = ['kind' => 'wins_hanging', 'squares' => [$move->to]];
        }
        if (MoveGenerator::isInCheck($after, $after->sideToMove)) {
            $found[] = ['kind' => 'check', 'squares' => [$after->kingSquare($after->sideToMove)]];
        }
        if ($target !== '') {
            $found[] = ['kind' => 'capture', 'squares' => [$move->to]];
        }

        return $found;
    }

    /***************************************
     * DETECTORS: THE PATTERN A TAG CLAIMS *
     ***************************************/

    /**
     * The first pattern that the browser's tags claim for the move and that
     * is really on the board, or null. $prefix says which tags count:
     * 'played:' for the move played, 'best:' for the engine's move.
     *
     * @param list<string> $tags (PHPStan strict code check)
     * @return array{kind: string, squares: list<int>}|null (PHPStan strict code check)
     */
    public static function claimedPattern(Position $before, Move $move, array $tags, string $prefix): ?array
    {
        $claimed = [];
        foreach ($tags as $tag) {
            if (str_starts_with($tag, $prefix)) {
                $claimed[] = substr($tag, strlen($prefix));
            }
        }
        if ($claimed === []) {
            return null;
        }
        foreach (self::patternsOf($before, $move) as $pattern) {
            if (in_array($pattern['kind'], $claimed, true)) {
                return $pattern;
            }
        }

        return null;
    }

    /**********************
     * DETECTORS: HELPERS *
     **********************/

    /**
     * The squares the piece on $square attacks (empty or not).
     *
     * @return list<int> (PHPStan strict code check)
     */
    private static function squaresAttackedBy(Position $position, int $square): array
    {
        $piece = $position->board[$square];
        $kind = strtolower($piece);
        $file = $square % 8;
        $rank = intdiv($square, 8);
        $squares = [];
        if ($kind === 'p') {
            $forward = Position::colourOf($piece) === Position::WHITE ? 1 : -1;
            foreach ([-1, 1] as $fileStep) {
                $to = Move::squareAt($file + $fileStep, $rank + $forward);
                if ($to !== null) {
                    $squares[] = $to;
                }
            }

            return $squares;
        }
        if ($kind === 'n' || $kind === 'k') {
            foreach ($kind === 'n' ? self::KNIGHT_STEPS : self::KING_STEPS as [$fileStep, $rankStep]) {
                $to = Move::squareAt($file + $fileStep, $rank + $rankStep);
                if ($to !== null) {
                    $squares[] = $to;
                }
            }

            return $squares;
        }
        $directions = match ($kind) {
            'b' => self::DIAGONAL,
            'r' => self::STRAIGHT,
            default => array_merge(self::STRAIGHT, self::DIAGONAL),
        };
        foreach ($directions as [$fileStep, $rankStep]) {
            $currentFile = $file + $fileStep;
            $currentRank = $rank + $rankStep;
            while (($to = Move::squareAt($currentFile, $currentRank)) !== null) {
                $squares[] = $to;
                if ($position->board[$to] !== '') {
                    break;
                }
                $currentFile += $fileStep;
                $currentRank += $rankStep;
            }
        }

        return $squares;
    }

    /**
     * The first square with a piece on the line from (file, rank), not counting the start.
     *
     * @param array<int, string> $board (PHPStan strict code check)
     */
    private static function firstPieceOnLine(array $board, int $file, int $rank, int $fileStep, int $rankStep): ?int
    {
        $currentFile = $file + $fileStep;
        $currentRank = $rank + $rankStep;
        while (($square = Move::squareAt($currentFile, $currentRank)) !== null) {
            if ($board[$square] !== '') {
                return $square;
            }
            $currentFile += $fileStep;
            $currentRank += $rankStep;
        }

        return null;
    }

    /** A piece's value, with the king counted as the most valuable. */
    private static function weight(string $piece): int
    {
        return strtolower($piece) === 'k' ? self::KING_WEIGHT : PieceValues::VALUES[strtolower($piece)];
    }
}
