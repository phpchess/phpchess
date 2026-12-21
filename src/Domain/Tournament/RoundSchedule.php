<?php

/******************************************
 * WHEN THE ROUNDS OF A TOURNAMENT HAPPEN *
 ******************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Tournament;

use PhpChess\Infra\Tournament\TournamentRepository;

/**
 * Called by TournamentRounds and the tournament pages. Answers the
 * questions about time: the calendar of the rounds (real dates for rounds
 * already started, planned dates for the rest), when a paired round may
 * start, and when check-in for the next round is open. Closing the
 * check-in marks everyone who did not check in as away for that round.
 * The time is passed in, never read here.
 */
final class RoundSchedule
{
    public function __construct(
        private readonly TournamentRepository $tournaments, // the tournaments, tournament_rounds, tournament_players and tournament_absences tables
    ) {
    }

    /************************************************
     * ROUND SCHEDULE: THE CALENDAR OF A TOURNAMENT *
     ************************************************/

    /**
     * The calendar of a tournament (A114): the rounds already started with
     * their real dates, then the rest as planned from there. Before the
     * start it is planned from the planned start ($startOverride for a
     * preview on the form). Timed tournaments have no deadlines: empty.
     *
     * @return list<array{round: int, start: int, deadline: int, isActual: bool}>
     */
    public function calendarOf(Tournament $tournament, int $playerCount, ?int $startOverride = null): array
    {
        if ($tournament->isTimed()) {
            return [];
        }
        $calendar = $tournament->calendar();
        $total = TournamentCalendar::roundCount($tournament, $playerCount);
        $rounds = [];
        $nextStart = $startOverride ?? $tournament->startsAt;
        foreach ($this->tournaments->rounds($tournament->id) as $round) {
            if ($round['startedAt'] === null) {
                continue;
            }
            $deadline = $round['deadlineAt'] ?? $round['startedAt'];
            $rounds[] = ['round' => $round['number'], 'start' => $round['startedAt'], 'deadline' => $deadline, 'isActual' => true];
            $nextStart = $tournament->hasEarlyRounds ? max($deadline, $round['closedAt'] ?? 0) : $calendar->nextRoundStart($deadline, $tournament->roundGapDays);
        }
        if ($nextStart === null) {
            return $rounds;
        }
        $planned = $calendar->plan($nextStart, max(0, $total - count($rounds)), $tournament->roundDays, $tournament->roundGapDays);
        foreach ($planned as $round) {
            $rounds[] = ['round' => count($rounds) + 1, 'start' => $round['start'], 'deadline' => $round['deadline'], 'isActual' => false];
        }

        return $rounds;
    }

    /*************************************************
     * ROUND SCHEDULE: WHEN A PAIRED ROUND MAY START *
     *************************************************/

    /**
     * When a paired round may start (A115). Round 1: at once (the
     * tournament has just started). Later rounds: after the previous
     * round's deadline plus the break, on a playable day; with "early
     * rounds" on, or in timed tournaments, as soon as the last one ends.
     */
    public function plannedStartOf(Tournament $tournament, int $number): int
    {
        if ($number <= 1 || $tournament->hasEarlyRounds || $tournament->isTimed()) {
            return 0;
        }
        $previous = $this->roundRow($tournament->id, $number - 1);
        if ($previous === null || $previous['deadlineAt'] === null) {
            return 0;
        }

        return $tournament->calendar()->nextRoundStart($previous['deadlineAt'], $tournament->roundGapDays);
    }

    /********************************************
     * ROUND SCHEDULE: THE OPEN CHECK-IN WINDOW *
     ********************************************/

    /**
     * When check-in for the next round is open, and until when (A117);
     * null when there is none open now.
     *
     * @return array{round: int, closesAt: int}|null
     */
    public function checkInWindow(Tournament $tournament, int $now): ?array
    {
        if (!$tournament->usesCheckIn()) {
            return null;
        }
        if ($tournament->isOpenForRegistration()) {
            if ($tournament->startsAt === null || $tournament->startsAt - $tournament->checkInMinutes * 60 > $now) {
                return null;
            }

            return ['round' => 1, 'closesAt' => $tournament->startsAt];
        }
        $round = $this->roundRow($tournament->id, $tournament->currentRound);
        if (!$tournament->isRunning() || $round === null || $round['state'] !== 'closed' || $round['closedAt'] === null) {
            return null;
        }

        return ['round' => $tournament->currentRound + 1, 'closesAt' => $round['closedAt'] + $tournament->checkInMinutes * 60];
    }

    /**************************************
     * ROUND SCHEDULE: CLOSE THE CHECK-IN *
     **************************************/

    /**
     * Check-in (A117, timed Swiss with check-in only): after a round closes
     * the players have check_in_minutes to check in for the next one; for
     * round 1 the window ends at the start. When it is over, everyone who
     * did not check in is marked away for that round, so the pairing leaves
     * them out (with the organiser's absence value). If nobody checked in
     * at all, check-in is ignored for that round, so a round is never empty.
     *
     * @param array{number: int, state: string, startedAt: ?int, deadlineAt: ?int, closedAt: ?int}|null $lastRound
     */
    public function closeCheckIn(Tournament $tournament, ?array $lastRound, int $now): bool
    {
        if (!$tournament->usesCheckIn()) {
            return true;
        }
        $windowEnd = $lastRound === null ? 0 : ($lastRound['closedAt'] ?? $now) + $tournament->checkInMinutes * 60;
        if ($windowEnd > $now) {
            return false;
        }
        $number = $tournament->currentRound + 1;
        $checkedIn = $this->tournaments->checkedIn($tournament->id, $number);
        if ($checkedIn === []) {
            return true;
        }
        $missing = 0;
        foreach ($this->tournaments->players($tournament->id) as $player) {
            if ($player->isActive() && !$player->isComputer && !in_array($player->userId, $checkedIn, true)) {
                $this->tournaments->addAbsence($tournament->id, $player->userId, $number);
                $missing++;
            }
        }
        if ($missing > 0) {
            $this->tournaments->log($tournament->id, null, 'not_checked_in', $missing . ' players, round ' . $number, $now);
        }

        return true;
    }

    /*****************************
     * ROUND SCHEDULE: ONE ROUND *
     *****************************/

    /**
     * One round of the tournament with its state and times, or null when
     * it has not been paired.
     *
     * @return array{number: int, state: string, startedAt: ?int, deadlineAt: ?int, closedAt: ?int}|null
     */
    public function roundRow(int $tournamentId, int $number): ?array
    {
        foreach ($this->tournaments->rounds($tournamentId) as $round) {
            if ($round['number'] === $number) {
                return $round;
            }
        }

        return null;
    }
}
