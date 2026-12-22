<?php

/*********************************
 * ANYTHING THAT MAKES REMINDERS *
 *********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

/**
 * Anything that makes reminders: tournaments now, teaching and
 * arranged sessions once they are built.
 *
 * A new source implements this and is added to the list in
 * Services::reminders() and Kernel::jobRunner().
 *
 * Used by SessionReminderSource and TournamentReminderSource.
 */
interface ReminderSource
{
    /********************************
     * REMINDER SOURCE: SWITCH NAME *
     ********************************/

    /** The switch in the reminder panel that turns this source on or off. */
    public function switchName(): string;

    /*********************************
     * REMINDER SOURCE: REMINDERS AT *
     *********************************/

    /**
     * The reminders due around this time.
     *
     * @return list<Reminder> (PHPStan strict code check)
     */
    public function remindersAt(int $now): array;
}
