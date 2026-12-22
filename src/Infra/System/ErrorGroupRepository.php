<?php

/*************************************
 * THE ERROR LOG, GROUPED BY MESSAGE *
 *************************************/

declare(strict_types=1);

namespace PhpChess\Infra\System;

use PhpChess\Infra\Repository;

/**
 * The error log, grouped by message (table error_groups).
 *
 * One row per kind of error. A repeat adds to "times" and moves "last_at".
 * "Mark handled" sets handled_at; the group waits again only when it
 * happens after that. "Ignore this kind" sets is_ignored until undone.
 *
 * Used by WorkList, ErrorReport and Services.
 */
final class ErrorGroupRepository extends Repository
{
    /**********************************
     * ERROR GROUP REPOSITORY: RECORD *
     **********************************/

    /** Counts one more occurrence of an error, creating its group when new. */
    public function record(string $fingerprint, string $kind, string $message, string $place, int $happenedAt): void
    {
        $when = self::dateTime($happenedAt);
        $this->database->run(
            'INSERT INTO ' . $this->table('error_groups') . ' (fingerprint, kind, message, place, times, first_at, last_at)'
            . ' VALUES (?, ?, ?, ?, 1, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE times = times + 1, last_at = GREATEST(last_at, VALUES(last_at)), place = VALUES(place)',
            [$fingerprint, mb_substr($kind, 0, 200), mb_substr($message, 0, 1000), mb_substr($place, 0, 300), $when, $when],
        );
    }

    /********************************
     * ERROR GROUP REPOSITORY: LIST *
     ********************************/

    /**
     * The groups, newest first.
     *
     * @return list<array{id: int, kind: string, message: string, place: string, times: int, first_at: int, last_at: int, handled_at: ?int, is_ignored: bool, is_waiting: bool}> (PHPStan strict code check)
     */
    public function list(int $limit = 200): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM ' . $this->table('error_groups') . ' ORDER BY last_at DESC LIMIT ' . max(1, $limit),
        );

        return array_map(function (array $row): array {
            $lastAt = self::timestampOrNull($row['last_at']) ?? 0;
            $handledAt = self::timestampOrNull($row['handled_at']);
            $isIgnored = self::intOf($row['is_ignored']) === 1;

            return [
                'id' => self::intOf($row['id']),
                'kind' => self::textOf($row['kind']),
                'message' => self::textOf($row['message']),
                'place' => self::textOf($row['place']),
                'times' => self::intOf($row['times']),
                'first_at' => self::timestampOrNull($row['first_at']) ?? 0,
                'last_at' => $lastAt,
                'handled_at' => $handledAt,
                'is_ignored' => $isIgnored,
                // Waiting: not ignored, and not handled since it last happened.
                'is_waiting' => !$isIgnored && ($handledAt === null || $lastAt > $handledAt),
            ];
        }, $rows);
    }

    /*****************************************
     * ERROR GROUP REPOSITORY: COUNT WAITING *
     *****************************************/

    /** How many groups wait for the admin (not ignored, not handled since). */
    public function countWaiting(): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('error_groups')
            . ' WHERE is_ignored = 0 AND (handled_at IS NULL OR last_at > handled_at)',
        ));
    }

    /*********************************************
     * ERROR GROUP REPOSITORY: OLDEST WAITING AT *
     *********************************************/

    /** The oldest time a waiting group last happened, or null when none waits. */
    public function oldestWaitingAt(): ?int
    {
        return self::timestampOrNull($this->database->fetchValue(
            'SELECT MIN(last_at) FROM ' . $this->table('error_groups')
            . ' WHERE is_ignored = 0 AND (handled_at IS NULL OR last_at > handled_at)',
        ));
    }

    /****************************************
     * ERROR GROUP REPOSITORY: MARK HANDLED *
     ****************************************/

    /** Notes that an admin dealt with this kind of error. */
    public function markHandled(int $groupId, int $now): void
    {
        $this->database->run('UPDATE ' . $this->table('error_groups') . ' SET handled_at = ? WHERE id = ?', [self::dateTime($now), $groupId]);
    }

    /***************************************
     * ERROR GROUP REPOSITORY: SET IGNORED *
     ***************************************/

    /** Hides this kind of error, or shows it again. */
    public function setIgnored(int $groupId, bool $ignored): void
    {
        $this->database->run('UPDATE ' . $this->table('error_groups') . ' SET is_ignored = ? WHERE id = ?', [$ignored ? 1 : 0, $groupId]);
    }
}
