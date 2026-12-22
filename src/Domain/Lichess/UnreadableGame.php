<?php

/*************************************************
 * THROWN BY PGNREADER WHEN A GAME CAN'T BE READ *
 *************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Lichess;

use RuntimeException;

/**
 * Thrown by PgnReader when a game can't be read: a bad tag line, an
 * illegal move, an unclosed comment. The message says why, in plain
 * English, for the admin's rejection log.
 *
 * Used in many places, among them ContentScanner, PgnReader and StudyPgn.
 */
final class UnreadableGame extends RuntimeException
{
}
