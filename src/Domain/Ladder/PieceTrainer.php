<?php

/*********************
 * THE PIECE TRAINER *
 *********************/

declare(strict_types=1);

namespace PhpChess\Domain\Ladder;

/**
 * The piece trainer: a lesson for the first chapters, where
 * one piece stands on an empty board and every square it can reach lights
 * up. The player taps or drags it around.
 *
 * Each piece has a few tasks, done in order:
 *   - "explore": move freely; the task is done after EXPLORE_MOVES moves;
 *   - "reach":   get to the star in at most `moves` moves; too many moves
 *                and the piece goes back to try again.
 *
 * The tasks are fixed here; their texts are in the language file as
 * "ladder.trainer.<piece>.<n>" and the intro as "ladder.trainer.<piece>.intro".
 * The browser (learn/piece-trainer.js) works out the squares itself.
 * The full lesson texts come later.
 *
 * Used by LadderBook, LadderAdminController and LadderController.
 */
final class PieceTrainer
{
    /** The pieces, with their letter on the board (white pieces). */
    public const array PIECES = [
        'pawn' => 'P',
        'king' => 'K',
        'bishop' => 'B',
        'knight' => 'N',
        'rook' => 'R',
        'queen' => 'Q',
    ];

    /** How many free moves finish an "explore" task. */
    public const int EXPLORE_MOVES = 3;

    /** The sample lessons: chapter => list of pieces, one lesson each. */
    public const array SAMPLES = [
        1 => ['pawn', 'king'],
        2 => ['bishop'],
        3 => ['knight'],
        4 => ['rook'],
        5 => ['queen'],
    ];

    /****************************
     * PIECE TRAINER: TASKS FOR *
     ****************************/

    /**
     * The tasks for one piece, in order.
     *
     * @return list<array{kind: string, from: string, star: string, moves: int}> (PHPStan strict code check)
     */
    public static function tasksFor(string $piece): array
    {
        $explore = static fn (string $from): array => ['kind' => 'explore', 'from' => $from, 'star' => '', 'moves' => self::EXPLORE_MOVES];
        $reach = static fn (string $from, string $star, int $moves): array => ['kind' => 'reach', 'from' => $from, 'star' => $star, 'moves' => $moves];

        return match ($piece) {
            'pawn' => [$explore('e2'), $reach('e2', 'e8', 5)],
            'king' => [$explore('e4'), $reach('a1', 'h8', 7)],
            'bishop' => [$explore('c1'), $reach('c1', 'g7', 2)],
            'knight' => [$explore('g1'), $reach('g1', 'e5', 2), $reach('b1', 'b5', 2)],
            'rook' => [$explore('a1'), $reach('a1', 'h8', 2)],
            'queen' => [$explore('d1'), $reach('d1', 'h8', 2)],
            default => [],
        };
    }

    /***************************
     * PIECE TRAINER: IS PIECE *
     ***************************/

    /** True for a piece the trainer knows. */
    public static function isPiece(string $piece): bool
    {
        return isset(self::PIECES[$piece]);
    }
}
