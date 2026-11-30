<?php

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

/**
 * Reminders for teaching sessions and other arranged sessions: the day
 * before, to everyone taking part (A176).
 *
 * This is the slot only. Sessions do not exist yet; Tutor-11 builds them and
 * fills remindersAt() from its own table, the same way as
 * TournamentReminderSource. The switch already shows in the reminder panel.
 */
final class SessionReminderSource implements ReminderSource
{
    public function switchName(): string
    {
        return 'sessions';
    }

    public function remindersAt(int $now): array
    {
        return [];
    }
}
