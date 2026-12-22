<?php

/********************************
 * A FINISHED GAME MOVE BY MOVE *
 ********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Domain\Chess\Move;
use PhpChess\Domain\Chess\MoveGenerator;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Chess\San;
use PhpChess\Domain\Study\MoveTree;

/**
 * Built by ReviewController; read by the analysis and the review. A
 * finished game replayed move by move: the position before every ply, the
 * moves and their SAN.
 *
 * Ply 0 is White's first move (or Black's, from a set position).
 * Every move is checked again with our rules; an illegal move stops the
 * line there (it can't happen for a stored game, but never trust it).
 */
final class GameLine
{
    /** @var list<Position> the position before each ply (PHPStan strict code check) */
    public readonly array $positions;

    /** @var list<Move> (PHPStan strict code check) */
    public readonly array $moves;

    /** @var list<string> (PHPStan strict code check) */
    public readonly array $sans;

    /** @param list<string> $uciMoves (PHPStan strict code check) */
    public function __construct(public readonly string $startFen, array $uciMoves)
    {
        $position = Position::fromFen($startFen);
        $positions = [];
        $moves = [];
        $sans = [];
        foreach ($uciMoves as $uci) {
            $wanted = Move::fromUci($uci);
            $move = $wanted === null ? null : MoveGenerator::findLegal($position, $wanted);
            if ($move === null) {
                break;
            }
            $positions[] = $position;
            $moves[] = $move;
            $sans[] = San::of($position, $move);
            $position = $position->play($move);
        }
        $this->positions = $positions;
        $this->moves = $moves;
        $this->sans = $sans;
    }

    /******************************
     * GAME LINE: NUMBER OF PLIES *
     ******************************/

    /**
     * How many plies the line has (an illegal move ends it early).
     */
    public function plyCount(): int
    {
        return count($this->moves);
    }

    /***************************************
     * GAME LINE: THE POSITION AFTER A PLY *
     ***************************************/

    /** The position after the ply. */
    public function after(int $ply): Position
    {
        return $this->positions[$ply]->play($this->moves[$ply]);
    }

    /******************************
     * GAME LINE: WHO PLAYS A PLY *
     ******************************/

    /** The side that plays the ply, 'w' or 'b'. */
    public function moverOf(int $ply): string
    {
        return $this->positions[$ply]->sideToMove;
    }

    /****************************
     * GAME LINE: A MOVE IN SAN *
     ****************************/

    /** The move's SAN in a position of this line (for "Nf3 was also possible"). */
    public function sanIn(int $ply, string $uci): string
    {
        $move = Move::fromUci($uci);
        $legal = $move === null ? null : MoveGenerator::findLegal($this->positions[$ply], $move);

        return $legal === null ? $uci : San::of($this->positions[$ply], $legal);
    }

    /***************************************
     * GAME LINE: THE GAME AS A STUDY TREE *
     ***************************************/

    /**
     * The game as a study tree, main line only; returns [tree, node number per ply].
     *
     * @return array{0: MoveTree, 1: list<int>} (PHPStan strict code check)
     */
    public function toTree(): array
    {
        $tree = new MoveTree($this->startFen);
        $nodes = [];
        $last = 0;
        foreach ($this->moves as $move) {
            $last = $tree->addMove($last, $move);
            $nodes[] = $last;
        }

        return [$tree, $nodes];
    }
}
