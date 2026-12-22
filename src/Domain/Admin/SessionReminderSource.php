<?php

/***************************************************************
 * REMINDERS FOR TEACHING SESSIONS AND OTHER ARRANGED SESSIONS *
 ***************************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

/**
 * Reminders for teaching sessions and other arranged sessions: the day
 * before, to everyone taking part.
 *
 * This is the slot only. Sessions do not exist yet; a later version builds them and
 * fills remindersAt() from its own table, the same way as
 * TournamentReminderSource. The switch already shows in the reminder panel.
 *
 * Used by Services.
 */
final class SessionReminderSource implements ReminderSource
{
    /****************************************
     * SESSION REMINDER SOURCE: SWITCH NAME *
     ****************************************/

    /** The switch that turns these reminders on and off. */
    public function switchName(): string
    {
        return 'sessions';
    }

    /*****************************************
     * SESSION REMINDER SOURCE: REMINDERS AT *
     *****************************************/

    /** Always empty: there are no sessions yet. */
    public function remindersAt(int $now): array
    {
        return [];
    }
}
