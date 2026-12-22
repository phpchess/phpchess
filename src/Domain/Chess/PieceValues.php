<?php

/****************************
 * WHAT EACH PIECE IS WORTH *
 ****************************/

declare(strict_types=1);

namespace PhpChess\Domain\Chess;

/**
 * Read by the game review (Detectors, MoveFacts, LineReading) and copied
 * into the browser's scripts (review/detectors.js, board/position-facts.js),
 * so the server and the browser count material the same way. These are
 * the values players learn: pawn 1, knight 3, bishop 3, rook 5, queen 9.
 * The king has no value for material.
 *
 * To change a value: edit it here (whole numbers only), then run
 *   php tools/piece-values.php --write
 * which writes the new values into the browser's scripts. A plain run of
 * the tool (and the CI check) fails while the copies differ from this file.
 *
 * The computer players' engine searches with its own, finer values and
 * does not read these.
 */
final class PieceValues
{
    /****************************
     * PIECE VALUES: THE VALUES *
     ****************************/

    /** Each piece's worth in pawns, by its lower-case FEN letter. */
    public const array VALUES = ['p' => 1, 'n' => 3, 'b' => 3, 'r' => 5, 'q' => 9, 'k' => 0];
}
