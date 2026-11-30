<?php

declare(strict_types=1);

namespace PhpChess\Infra\System;

use PhpChess\Infra\Repository;

/**
 * Messages from members to the admins (table admin_messages, A174).
 *
 * Any admin may read them. A message is unread until an admin opens it,
 * and it goes out once in the daily summary email (summarised_at).
 */
final class AdminMessageRepository extends Repository
{
    public function create(int $senderId, string $subject, string $body): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('admin_messages') . ' (sender_id, subject, body, created_at) VALUES (?, ?, ?, ?)',
            [$senderId, mb_substr($subject, 0, 200), $body, $this->now()],
        );

        return $this->database->lastInsertId();
    }

    /**
     * The newest messages first, with the sender's name.
     *
     * @return list<array{id: int, sender_id: int, sender: string, subject: string, body: string, created_at: int, read_at: ?int}>
     */
    public function list(int $limit = 100): array
    {
        $rows = $this->database->fetchAll(
            'SELECT m.*, u.username FROM ' . $this->table('admin_messages') . ' m'
            . ' LEFT JOIN ' . $this->table('users') . ' u ON u.id = m.sender_id'
            . ' ORDER BY m.created_at DESC LIMIT ' . max(1, $limit),
        );

        return array_map(fn (array $row): array => [
            'id' => self::intOf($row['id']),
            'sender_id' => self::intOf($row['sender_id']),
            'sender' => self::textOf($row['username']),
            'subject' => self::textOf($row['subject']),
            'body' => self::textOf($row['body']),
            'created_at' => self::timestampOrNull($row['created_at']) ?? 0,
            'read_at' => self::timestampOrNull($row['read_at']),
        ], $rows);
    }

    public function markRead(int $messageId, int $now): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('admin_messages') . ' SET read_at = ? WHERE id = ? AND read_at IS NULL',
            [self::dateTime($now), $messageId],
        );
    }

    public function countUnread(): int
    {
        return self::intOf($this->database->fetchValue('SELECT COUNT(*) FROM ' . $this->table('admin_messages') . ' WHERE read_at IS NULL'));
    }

    /** When the oldest unread message came, or null. */
    public function oldestUnreadAt(): ?int
    {
        return self::timestampOrNull($this->database->fetchValue('SELECT MIN(created_at) FROM ' . $this->table('admin_messages') . ' WHERE read_at IS NULL'));
    }

    /** How many messages one member sent since a time (a simple flood limit). */
    public function countSentSince(int $senderId, int $since): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('admin_messages') . ' WHERE sender_id = ? AND created_at >= ?',
            [$senderId, self::dateTime($since)],
        ));
    }

    /** How many messages have not been in a summary email yet. */
    public function countNotSummarised(): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('admin_messages') . ' WHERE summarised_at IS NULL AND read_at IS NULL',
        ));
    }

    /** Notes that every unread message has been in a summary email. */
    public function markAllSummarised(int $now): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('admin_messages') . ' SET summarised_at = ? WHERE summarised_at IS NULL',
            [self::dateTime($now)],
        );
    }
}
