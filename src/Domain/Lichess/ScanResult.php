<?php

/**********************************
 * WHAT THE CONTENT SCANNER FOUND *
 **********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Lichess;

/**
 * What the content scanner found: the games that passed, and one
 * plain reason for every game that did not ("game 3: holds a blocked word").
 *
 * Used by ContentScanner and StudyImport.
 */
final class ScanResult
{
    /**
     * @param list<ReadGame> $accepted (PHPStan strict code check)
     * @param list<string> $rejected (PHPStan strict code check)
     */
    public function __construct(
        public readonly array $accepted,
        public readonly array $rejected,
    ) {
    }
}
