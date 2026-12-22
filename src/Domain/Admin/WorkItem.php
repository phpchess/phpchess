<?php

/***********************************
 * ONE LINE OF THE ADMIN WORK LIST *
 ***********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

/**
 * One line of the admin work list.
 *
 * - languageKey, values: its text in lang/en.php;
 * - link:          the page where it is done, from the site's root;
 * - count:         how many are waiting (0 for a line that only informs);
 * - isWaiting:     true when the admin should act; false for information;
 * - waitingSince:  since when it waits (Unix time), for the summary email, or null;
 * - adviceKey:     a plain-language "what to do" text, or ''.
 *
 * Used by WorkList and AdminSummaryJob.
 */
final readonly class WorkItem
{
    /** @param array<string, string|int> $values (PHPStan strict code check) */
    public function __construct(
        public string $languageKey,
        public array $values,
        public string $link,
        public int $count,
        public bool $isWaiting,
        public ?int $waitingSince = null,
        public string $adviceKey = '',
    ) {
    }
}
