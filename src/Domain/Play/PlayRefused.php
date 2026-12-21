<?php

/**************************************
 * A REFUSED GAME OR CHALLENGE ACTION *
 **************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

use RuntimeException;

/**
 * Thrown by Games, Challenges, Vacations and the computer games when an
 * action is refused: not your turn, an illegal move, a game already over,
 * a challenge already taken. The message is a language key (for example
 * "play.not_your_turn"), which the controller turns into text with the
 * Translator, or into an API error code; "values" fills in the text's
 * placeholders.
 */
final class PlayRefused extends RuntimeException
{
    /**
     * @param array<string, string|int> $values (PHPStan strict code check)
     */
    public function __construct(public readonly string $languageKey, public readonly array $values = [])
    {
        parent::__construct($languageKey);
    }
}
