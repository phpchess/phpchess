<?php

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

/**
 * Anything that makes reminders (A176): tournaments now, teaching and
 * arranged sessions when Tutor-11 builds them.
 *
 * A new source implements this and is added to the list in
 * Services::reminders() and Kernel::jobRunner().
 */
interface ReminderSource
{
    /** The switch in the reminder panel that turns this source on or off. */
    public function switchName(): string;

    /**
     * The reminders due around this time.
     *
     * @return list<Reminder>
     */
    public function remindersAt(int $now): array;
}
