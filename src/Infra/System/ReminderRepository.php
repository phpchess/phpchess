<?php

/*********************************************************************
 * WHAT THE REMINDERS LOOK AT, AND WHICH REMINDERS WERE ALREADY SENT *
 *********************************************************************/

declare(strict_types=1);

namespace PhpChess\Infra\System;

use PhpChess\Infra\Repository;

/**
 * What the reminders look at, and which reminders were already sent
 * (table reminders_sent).
 *
 * The tournament questions are here, not in TournamentRepository, because
 * they are asked for the organisers and admins, across all tournaments.
 *
 * Used by TournamentReminderSource, WorkList, AdminSummaryJob, Kernel and
 * Services.
 */
final class ReminderRepository extends Repository
{
    /*********************************
     * REMINDER REPOSITORY: WAS SENT *
     *********************************/

    /** True when this member already got this reminder. */
    public function wasSent(string $code, int $refId, int $userId): bool
    {
        return $this->database->fetchValue(
            'SELECT 1 FROM ' . $this->table('reminders_sent') . ' WHERE code = ? AND ref_id = ? AND user_id = ?',
            [$code, $refId, $userId],
        ) !== null;
    }

    /**********************************
     * REMINDER REPOSITORY: MARK SENT *
     **********************************/

    /** Notes that this member got this reminder. */
    public function markSent(string $code, int $refId, int $userId): void
    {
        $this->database->run(
            'INSERT IGNORE INTO ' . $this->table('reminders_sent') . ' (code, ref_id, user_id, sent_at) VALUES (?, ?, ?, ?)',
            [$code, $refId, $userId, $this->now()],
        );
    }

    /*****************************************************
     * REMINDER REPOSITORY: TOURNAMENTS STARTING BETWEEN *
     *****************************************************/

    /**
     * Tournaments still taking players that start between two times.
     *
     * @return list<array{id: int, name: string, starts_at: int}> (PHPStan strict code check)
     */
    public function tournamentsStartingBetween(int $from, int $to): array
    {
        $rows = $this->database->fetchAll(
            'SELECT id, name, starts_at FROM ' . $this->table('tournaments')
            . " WHERE status = 'registration' AND starts_at IS NOT NULL AND starts_at >= ? AND starts_at < ? ORDER BY starts_at",
            [self::dateTime($from), self::dateTime($to)],
        );

        return array_map(fn (array $row): array => [
            'id' => self::intOf($row['id']),
            'name' => self::textOf($row['name']),
            'starts_at' => self::timestampOrNull($row['starts_at']) ?? 0,
        ], $rows);
    }

    /***************************************
     * REMINDER REPOSITORY: OVERDUE ROUNDS *
     ***************************************/

    /**
     * Rounds of running tournaments past their deadline and not closed.
     *
     * @return list<array{id: int, name: string, round: int, deadline_at: int}> (PHPStan strict code check)
     */
    public function overdueRounds(int $now): array
    {
        $rows = $this->database->fetchAll(
            'SELECT t.id, t.name, r.number, r.deadline_at FROM ' . $this->table('tournament_rounds') . ' r'
            . ' JOIN ' . $this->table('tournaments') . ' t ON t.id = r.tournament_id'
            . " WHERE t.status = 'running' AND t.is_paused = 0 AND r.closed_at IS NULL AND r.deadline_at IS NOT NULL AND r.deadline_at < ?"
            . ' ORDER BY r.deadline_at LIMIT 50',
            [self::dateTime($now)],
        );

        return array_map(fn (array $row): array => [
            'id' => self::intOf($row['id']),
            'name' => self::textOf($row['name']),
            'round' => self::intOf($row['number']),
            'deadline_at' => self::timestampOrNull($row['deadline_at']) ?? 0,
        ], $rows);
    }

    /********************************************
     * REMINDER REPOSITORY: COUNT OPEN DISPUTES *
     ********************************************/

    /** How many tournament disputes wait for a decision (adjudication requests). */
    public function countOpenDisputes(): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('tournament_disputes') . " WHERE state = 'open'",
        ));
    }

    /**************************************
     * REMINDER REPOSITORY: ORGANISER IDS *
     **************************************/

    /**
     * The people who run a tournament: its creator and its organisers.
     *
     * @return list<int> (PHPStan strict code check)
     */
    public function organiserIds(int $tournamentId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT created_by AS user_id FROM ' . $this->table('tournaments') . ' WHERE id = ?'
            . ' UNION SELECT user_id FROM ' . $this->table('tournament_organisers') . ' WHERE tournament_id = ?',
            [$tournamentId, $tournamentId],
        );

        return array_values(array_unique(array_map(fn (array $row): int => self::intOf($row['user_id']), $rows)));
    }
}
