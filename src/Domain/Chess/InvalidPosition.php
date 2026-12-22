<?php

/*************************************
 * A POSITION NO GAME CAN START FROM *
 *************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Chess;

use RuntimeException;

/**
 * Thrown by Position when a FEN text is not a position a game can start from.
 * The message says what is wrong, in plain English, for the admin or player.
 */
final class InvalidPosition extends RuntimeException
{
}
