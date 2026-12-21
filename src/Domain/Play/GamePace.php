<?php

/************************************
 * CHANGE THE PACE OF RUNNING GAMES *
 ************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

use PhpChess\Infra\Database;
use PhpChess\Infra\Play\GameRepository;
use PhpChess\Infra\Play\VacationRepository;

/**
 * Called by the GameController and Vacations. Both players together can
 * change the pace of a running game: to a time control ("10+5") or to
 * days per move ("3d"). One proposes, the other accepts; the change runs
 * in one transaction with the game row locked. After a vacation change,
 * the deadlines of a player's correspondence games are worked out again
 * here. The time is passed in, never read here.
 */
final class GamePace
{
    public function __construct(
        private readonly Database $database,              // the database connection, for the transactions
        private readonly GameRepository $games,           // the games table
        private readonly LockedGames $lockedGames,        // locks a game for one of its players (games table)
        private readonly VacationRepository $vacations,   // the vacation_days table
        private readonly PlayLimits $limits,              // the admin's limits (games and settings tables)
    ) {
    }

    /*********************************
     * GAME PACE: PROPOSE A NEW PACE *
     *********************************/

    /**
     * Proposes a new pace: a time control ("10+5") or days per move ("3d").
     * When the opponent already proposed the same, it is agreed at once.
     * Refuses the pace the game already has, or one the admin does not allow.
     */
    public function proposePace(int $gameId, int $userId, string $offer, int $now, int $nowMs): void
    {
        $offer = $this->checkedPaceOffer($offer);
        $this->database->transaction(function () use ($gameId, $userId, $offer, $now, $nowMs): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if ($offer === self::paceOf($game)) {
                throw new PlayRefused('play.pace_unchanged');
            }
            if ($game->paceOfferedBy === $game->opponentOf($userId) && $game->paceOffer === $offer) {
                $this->changePace($game, $offer, $now, $nowMs);

                return;
            }
            $this->games->setPaceOffer($game->id, $userId, $offer);
        });
    }

    /********************************
     * GAME PACE: ACCEPT A NEW PACE *
     ********************************/

    /** Accepts the opponent's pace proposal: the game changes pace now. Refuses when there is none. */
    public function acceptPace(int $gameId, int $userId, int $now, int $nowMs): void
    {
        $this->database->transaction(function () use ($gameId, $userId, $now, $nowMs): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if ($game->paceOfferedBy !== $game->opponentOf($userId) || $game->paceOffer === null) {
                throw new PlayRefused('play.no_pace_offer');
            }
            $this->changePace($game, $game->paceOffer, $now, $nowMs);
        });
    }

    /*********************************
     * GAME PACE: DECLINE A NEW PACE *
     *********************************/

    /** Declines the opponent's pace proposal, or takes back one's own. */
    public function declinePace(int $gameId, int $userId): void
    {
        $this->database->transaction(function () use ($gameId, $userId): void {
            $game = $this->lockedGames->runningForPlayer($gameId, $userId);
            if ($game->paceOfferedBy !== null) {
                $this->games->setPaceOffer($game->id, null, null);
            }
        });
    }

    /***************************
     * GAME PACE: PACE AS TEXT *
     ***************************/

    /** The pace of a game as a pace offer writes it: "10+5" or "3d". */
    public static function paceOf(Game $game): string
    {
        return $game->timeControl ?? ($game->daysPerMove ?? 0) . Game::PACE_DAYS_SUFFIX;
    }

    /*********************************************
     * GAME PACE: RECOMPUTE A PLAYER'S DEADLINES *
     *********************************************/

    /** Works out again the deadline of every correspondence game where the player is to move (after a vacation change). */
    public function recomputeDeadlinesOf(int $userId, int $now): void
    {
        foreach ($this->games->runningCorrespondenceGamesOf($userId) as $game) {
            if ($game->playerToMoveId() !== $userId || $game->daysPerMove === null) {
                continue;
            }
            $turnStartedAt = $game->lastMoveAt ?? $game->startedAt;
            $this->games->setDeadline($game->id, Clocks::deadline($turnStartedAt, $game->daysPerMove, $this->vacations->daysFromMoment($userId, $turnStartedAt)));
        }
    }

    /****************************************
     * GAME PACE: HELPERS FOR CHANGING PACE *
     ****************************************/

    /**
     * Changes the pace of the locked game. To timed: both players must be
     * online and within the live-game limits; both clocks restart at the
     * base time. To correspondence: the days per move start now. The rating
     * category (speed) stays the one the game started with.
     */
    private function changePace(Game $game, string $offer, int $now, int $nowMs): void
    {
        $control = TimeControl::fromText($offer);
        if ($control !== null) {
            foreach ([$game->whiteId, $game->blackId] as $playerId) {
                $seenAt = $game->seenAtBy($playerId);
                if ($seenAt === null || $now - $seenAt > Game::ONLINE_SECONDS) {
                    throw new PlayRefused('play.pace_needs_both_online');
                }
            }
            if (!$game->isTimed()) {
                $this->limits->checkLiveLimits([$game->whiteId, $game->blackId]);
            }
            $this->games->switchToTimed($game->id, $control->text(), $control->baseMs(), $control->incrementMs(), $nowMs, TimedClock::latestFlagMs($control->baseMs(), $nowMs));

            return;
        }
        $days = (int) rtrim($offer, Game::PACE_DAYS_SUFFIX);
        $deadline = Clocks::deadline($now, $days, $this->vacations->daysFromMoment($game->playerToMoveId(), $now));
        $this->games->switchToCorrespondence($game->id, $days, $deadline);
    }

    /** A pace offer as stored ("3d" or "10+5"); refuses days out of range or a time control the admin does not allow. */
    private function checkedPaceOffer(string $offer): string
    {
        $offer = trim($offer);
        if (preg_match('/^(\d{1,2})d$/', $offer, $match) === 1) {
            $days = (int) $match[1];
            if ($days < 1 || $days > $this->limits->maximumDays()) {
                throw new PlayRefused('challenge.days_out_of_range', ['max' => $this->limits->maximumDays()]);
            }

            return $days . Game::PACE_DAYS_SUFFIX;
        }

        return $this->limits->checkedTimeControl($offer)->text();
    }
}
