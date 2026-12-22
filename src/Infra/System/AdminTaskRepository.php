<?php

/***********************************
 * RECURRING TASKS WITH A DUE DATE *
 ***********************************/

declare(strict_types=1);

namespace PhpChess\Infra\System;

use PhpChess\Infra\Repository;

/**
 * Recurring tasks with a due date (table admin_tasks).
 *
 * A task belongs to a role ('admin' or 'teacher'), and either to everyone
 * with that role (owner_id NULL) or to one person. Ticking a task off moves
 * its due date on by its interval, counted from today.
 *
 * Used in many places, among them WorkList, AdminInboxController and
 * ContactAdminController.
 */
final class AdminTaskRepository extends Repository
{
    public const string ROLE_ADMIN = 'admin';
    public const string ROLE_TEACHER = 'teacher';

    /***********************************
     * ADMIN TASK REPOSITORY: LIST FOR *
     ***********************************/

    /**
     * The tasks one person sees for one role, the soonest due first.
     *
     * @return list<array{id: int, role: string, owner_id: ?int, code: string, title: string, interval_days: int, due_at: int, done_at: ?int}> (PHPStan strict code check)
     */
    public function listFor(string $role, int $userId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM ' . $this->table('admin_tasks') . ' WHERE role = ? AND (owner_id IS NULL OR owner_id = ?) ORDER BY due_at, id',
            [$role, $userId],
        );

        return array_map(fn (array $row): array => [
            'id' => self::intOf($row['id']),
            'role' => self::textOf($row['role']),
            'owner_id' => self::intOrNull($row['owner_id']),
            'code' => self::textOf($row['code']),
            'title' => self::textOf($row['title']),
            'interval_days' => self::intOf($row['interval_days']),
            'due_at' => self::timestampOrNull($row['due_at']) ?? 0,
            'done_at' => self::timestampOrNull($row['done_at']),
        ], $rows);
    }

    /*********************************
     * ADMIN TASK REPOSITORY: CREATE *
     *********************************/

    /** Adds an own task; the first time it is due is $firstDueAt. */
    public function create(string $role, ?int $ownerId, string $title, int $intervalDays, int $firstDueAt): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('admin_tasks') . " (role, owner_id, code, title, interval_days, due_at) VALUES (?, ?, '', ?, ?, ?)",
            [$role, $ownerId, mb_substr($title, 0, 200), $intervalDays, self::dateTime($firstDueAt)],
        );

        return $this->database->lastInsertId();
    }

    /*******************************
     * ADMIN TASK REPOSITORY: FIND *
     *******************************/

    /**
     * One task, or null.
     *
     * @return array{id: int, role: string, owner_id: ?int, code: string, interval_days: int}|null (PHPStan strict code check)
     */
    public function find(int $taskId): ?array
    {
        $row = $this->database->fetchRow('SELECT id, role, owner_id, code, interval_days FROM ' . $this->table('admin_tasks') . ' WHERE id = ?', [$taskId]);
        if ($row === null) {
            return null;
        }

        return [
            'id' => self::intOf($row['id']),
            'role' => self::textOf($row['role']),
            'owner_id' => self::intOrNull($row['owner_id']),
            'code' => self::textOf($row['code']),
            'interval_days' => self::intOf($row['interval_days']),
        ];
    }

    /***********************************
     * ADMIN TASK REPOSITORY: TICK OFF *
     ***********************************/

    /** Ticks a task off: done now, due again after its interval. */
    public function tickOff(int $taskId, int $now, int $intervalDays): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('admin_tasks') . ' SET done_at = ?, due_at = ? WHERE id = ?',
            [self::dateTime($now), self::dateTime($now + $intervalDays * 86400), $taskId],
        );
    }

    /***************************************************
     * ADMIN TASK REPOSITORY: TEACHER TASKS DUE BEFORE *
     ***************************************************/

    /**
     * Teachers' own tasks due before a time, for their summary email.
     *
     * @return list<array{owner_id: int, title: string, due_at: int}> (PHPStan strict code check)
     */
    public function teacherTasksDueBefore(int $before): array
    {
        $rows = $this->database->fetchAll(
            'SELECT owner_id, title, due_at FROM ' . $this->table('admin_tasks')
            . " WHERE role = 'teacher' AND owner_id IS NOT NULL AND due_at < ? ORDER BY owner_id, due_at",
            [self::dateTime($before)],
        );

        return array_map(fn (array $row): array => [
            'owner_id' => self::intOf($row['owner_id']),
            'title' => self::textOf($row['title']),
            'due_at' => self::timestampOrNull($row['due_at']) ?? 0,
        ], $rows);
    }

    /*************************************
     * ADMIN TASK REPOSITORY: DELETE OWN *
     *************************************/

    /** Removes an own task (built-in tasks have a code and stay). */
    public function deleteOwn(int $taskId): void
    {
        $this->database->run('DELETE FROM ' . $this->table('admin_tasks') . " WHERE id = ? AND code = ''", [$taskId]);
    }
}
