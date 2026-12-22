<?php

/**********************
 * THE REMINDER PANEL *
 **********************/

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

use PhpChess\Infra\System\SettingsRepository;

/**
 * The reminder panel: each reminder on or off, and the
 * summary email for things that wait too long.
 *
 * Settings: "reminders.<name>" for each name in NAMES (all on by default),
 * "reminders.summary_on" (on) and "reminders.summary_days" (14).
 * A teacher or club admin can switch their own summary off:
 * "reminders.summary_off.<user id>".
 *
 * Used by WorkList, AdminInboxController, AdminSummaryJob, Kernel and
 * Services.
 */
final class ReminderSwitches
{
    /** The reminders, in the order of the panel. */
    public const array NAMES = ['backup', 'errors', 'messages', 'tasks', 'tournaments', 'sessions'];

    public const int DEFAULT_SUMMARY_DAYS = 14;

    public function __construct(
        private readonly SettingsRepository $settings // reads and writes the site settings (settings table)
    ) {
    }

    /****************************
     * REMINDER SWITCHES: IS ON *
     ****************************/

    /** True when this kind of reminder is switched on (the default). */
    public function isOn(string $name): bool
    {
        return $this->settings->getBool('reminders.' . $name, true);
    }

    /***************************
     * REMINDER SWITCHES: SAVE *
     ***************************/

    /**
     * Saves the admin's choices: each kind of reminder, and the summary
     * email.
     *
     * @param array<string, bool> $choices  name => on (PHPStan strict code check)
     */
    public function save(array $choices, bool $summaryOn, int $summaryDays): void
    {
        foreach (self::NAMES as $name) {
            $this->settings->set('reminders.' . $name, $choices[$name] ?? false);
        }
        $this->settings->set('reminders.summary_on', $summaryOn);
        $this->settings->set('reminders.summary_days', max(1, min(365, $summaryDays)));
    }

    /************************************
     * REMINDER SWITCHES: IS SUMMARY ON *
     ************************************/

    /** True when the summary email to the admins is switched on (the default). */
    public function isSummaryOn(): bool
    {
        return $this->settings->getBool('reminders.summary_on', true);
    }

    /***********************************
     * REMINDER SWITCHES: SUMMARY DAYS *
     ***********************************/

    /** After how many days of waiting an item goes into the summary email. */
    public function summaryDays(): int
    {
        return $this->settings->getInt('reminders.summary_days', self::DEFAULT_SUMMARY_DAYS);
    }

    /*****************************************
     * REMINDER SWITCHES: IS SUMMARY OFF FOR *
     *****************************************/

    /** True when this person switched their own summary email off. */
    public function isSummaryOffFor(int $userId): bool
    {
        return $this->settings->getBool('reminders.summary_off.' . $userId);
    }

    /******************************************
     * REMINDER SWITCHES: SET SUMMARY OFF FOR *
     ******************************************/

    /** One admin stops the summary email, or gets it again. */
    public function setSummaryOffFor(int $userId, bool $off): void
    {
        $this->settings->set('reminders.summary_off.' . $userId, $off);
    }
}
