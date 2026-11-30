<?php

declare(strict_types=1);

namespace PhpChess\Domain\Admin;

use PhpChess\Infra\System\ReminderRepository;

/**
 * Tournament reminders for the people who run them (A176).
 *
 * - "starts tomorrow": a tournament still taking players starts within the
 *   next day; its organisers get a reminder the day before.
 * - "round overdue": a round is past its deadline and not closed; the
 *   organisers should look at the unfinished games.
 *
 * The players' own reminders (round paired, check-in) are in
 * Domain/Tournament/TournamentReminders.php and stay as they are.
 */
final class TournamentReminderSource implements ReminderSource
{
    public function __construct(private readonly ReminderRepository $repository)
    {
    }

    public function switchName(): string
    {
        return 'tournaments';
    }

    public function remindersAt(int $now): array
    {
        $reminders = [];
        foreach ($this->repository->tournamentsStartingBetween($now, $now + 86400) as $tournament) {
            $reminders[] = new Reminder(
                'tournament_starts',
                $tournament['id'],
                'reminders.tournament_starts',
                ['name' => $tournament['name'], 'time' => gmdate('Y-m-d H:i', $tournament['starts_at']) . ' UTC'],
                '/tournaments/' . $tournament['id'],
                $tournament['starts_at'],
                $this->repository->organiserIds($tournament['id']),
            );
        }
        foreach ($this->repository->overdueRounds($now) as $round) {
            $reminders[] = new Reminder(
                'tournament_round_overdue_' . $round['round'],
                $round['id'],
                'reminders.tournament_round_overdue',
                ['name' => $round['name'], 'round' => $round['round']],
                '/tournaments/' . $round['id'],
                $round['deadline_at'],
                $this->repository->organiserIds($round['id']),
            );
        }

        return $reminders;
    }
}
