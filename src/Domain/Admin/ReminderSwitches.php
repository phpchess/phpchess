<?php

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

use PhpChess\Infra\System\SettingsRepository;

/**
 * The reminder panel (A167, A171, A176): each reminder on or off, and the
 * summary email for things that wait too long.
 *
 * Settings: "reminders.<name>" for each name in NAMES (all on by default),
 * "reminders.summary_on" (on) and "reminders.summary_days" (14).
 * A teacher or club admin can switch their own summary off:
 * "reminders.summary_off.<user id>".
 */
final class ReminderSwitches
{
    /** The reminders, in the order of the panel. */
    public const array NAMES = ['backup', 'errors', 'messages', 'tasks', 'tournaments', 'sessions'];

    public const int DEFAULT_SUMMARY_DAYS = 14;

    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    public function isOn(string $name): bool
    {
        return $this->settings->getBool('reminders.' . $name, true);
    }

    /** @param array<string, bool> $choices  name => on */
    public function save(array $choices, bool $summaryOn, int $summaryDays): void
    {
        foreach (self::NAMES as $name) {
            $this->settings->set('reminders.' . $name, $choices[$name] ?? false);
        }
        $this->settings->set('reminders.summary_on', $summaryOn);
        $this->settings->set('reminders.summary_days', max(1, min(365, $summaryDays)));
    }

    public function isSummaryOn(): bool
    {
        return $this->settings->getBool('reminders.summary_on', true);
    }

    /** After how many days of waiting an item goes into the summary email. */
    public function summaryDays(): int
    {
        return $this->settings->getInt('reminders.summary_days', self::DEFAULT_SUMMARY_DAYS);
    }

    /** True when this person switched their own summary email off. */
    public function isSummaryOffFor(int $userId): bool
    {
        return $this->settings->getBool('reminders.summary_off.' . $userId);
    }

    public function setSummaryOffFor(int $userId, bool $off): void
    {
        $this->settings->set('reminders.summary_off.' . $userId, $off);
    }
}
