<?php

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

/**
 * One reminder: something with a date that someone should act on (A176).
 *
 * - code:          what kind of reminder, for example "tournament_starts";
 *                  together with refId it makes sure it is sent only once;
 * - refId:         the thing it is about (a tournament's id, a session's id);
 * - languageKey:   its text in lang/en.php, with values filled in;
 * - link:          the page to open, from the site's root ("/tournaments/3");
 * - dueAt:         when it is about (Unix time);
 * - recipientIds:  who gets it by email; the admins see every reminder in
 *                  the work list anyway.
 */
final readonly class Reminder
{
    /**
     * @param array<string, string|int> $values
     * @param list<int> $recipientIds
     */
    public function __construct(
        public string $code,
        public int $refId,
        public string $languageKey,
        public array $values,
        public string $link,
        public int $dueAt,
        public array $recipientIds,
    ) {
    }
}
