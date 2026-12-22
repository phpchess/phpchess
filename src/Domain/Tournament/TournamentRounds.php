<?php

/***********************************
 * RUN A TOURNAMENT ROUND BY ROUND *
 ***********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Tournament;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Identity\User;
use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Play\GameEndings;
use PhpChess\Domain\Play\Games;
use PhpChess\Domain\Play\PlayRefused;
use PhpChess\Domain\Rating\Ratings;
use PhpChess\Infra\Database;
use PhpChess\Infra\Play\GameRepository;
use PhpChess\Infra\Tournament\TournamentRepository;

/**
 * Called by the round job every minute, by the tournament pages and by the
 * organiser's buttons. Runs a tournament round by round.
 *
 * The life of a round:
 *
 *   paired  -> running -> closed
 *
 * 1. **Pairing**: the boards of the next round are made for the format:
 *    Berger tables (Round Robin, each League division), the Dutch system
 *    (Swiss) or the bracket (knockout). Byes are decided at once.
 * 2. **Start**: every board gets a real game (Games::startForTournament).
 *    When the organiser wants to check the pairings first (confirm
 *    pairings), the round waits as "paired" and may be paired again.
 * 3. **Deadline** (correspondence): a board still running at its deadline
 *    is decided by the tournament's forfeit rule, shown on its page,
 *    through GameEndings::end and unrated. Timed games end by their clocks.
 * 4. **Close**: when every board is decided the round closes and the next
 *    one is paired; after the last round the tournament is finished.
 *
 * Who plays whom is worked out by RoundPairing; when rounds happen
 * (calendar, check-in, planned starts) by RoundSchedule.
 *
 * tick() does whatever is due. The job runner calls it every minute, and
 * every tournament page calls it too, so nothing waits for the job runner.
 * A named database lock per tournament makes sure two requests
 * never pair the same round twice.
 *
 * Absent players: in Swiss they get an absence bye; in Round Robin
 * and League their board is postponed and starts when they are back.
 */
final class TournamentRounds
{
    // --- The forfeit rules for a board still running at the deadline ---
    /** The player to move loses (the default). */
    public const string FORFEIT_LOSS_ON_TIME = 'loss_on_time';
    /** The game is scored as a draw. */
    public const string FORFEIT_DRAW = 'draw';
    /** The organiser decides each board; the round stays open until then. */
    public const string FORFEIT_ORGANISER = 'organiser';
    public const array FORFEIT_RULES = [self::FORFEIT_LOSS_ON_TIME, self::FORFEIT_DRAW, self::FORFEIT_ORGANISER];

    /** How long tick() waits for another request working on the same tournament. */
    private const int LOCK_WAIT_SECONDS = 5;

    /** Steps tick() takes at most at once (close, pair, start ...), so a page stays quick. */
    private const int MOST_STEPS_PER_TICK = 4;

    public function __construct(
        private readonly Database $database,                // the database connection, for the lock and the transactions
        private readonly TournamentRepository $tournaments, // the tournament_* tables: rounds, pairings, players, absences, check-ins, log
        private readonly Games $games,                      // starts the games (games table)
        private readonly GameEndings $endings,              // ends games by the forfeit rule (games table)
        private readonly GameRepository $gameRecords,       // reads the games table
        private readonly Ratings $ratings,                  // the players' ratings (ratings table)
        private readonly TournamentAccess $access,          // who may manage the tournament
        private readonly RoundPairing $pairing,             // who plays whom
        private readonly RoundSchedule $schedule,           // when rounds happen
    ) {
    }

    /*******************************************
     * TOURNAMENT ROUNDS: START THE TOURNAMENT *
     *******************************************/

    /**
     * Starts the tournament: seeds the players by rating (League: as placed
     * in the editor), checks there are enough of them, and pairs round 1.
     */
    public function start(Tournament $tournament, User $manager, int $now): void
    {
        if (!$this->access->mayManage($tournament, $manager)) {
            throw new ActionRefused('tournament.not_allowed');
        }
        $this->begin($tournament, $manager->id, $now);
    }

    /** The start itself, for the organiser's button and the planned start; $actorId null = the round job. */
    private function begin(Tournament $tournament, ?int $actorId, int $now): void
    {
        if (!$tournament->isOpenForRegistration()) {
            throw new ActionRefused('tournament.already_started');
        }
        $players = array_values(array_filter($this->tournaments->players($tournament->id), fn (TournamentPlayer $player): bool => $player->isActive()));
        if (count($players) < 2) {
            throw new ActionRefused('tournament.too_few_players');
        }
        $this->checkClassRules($players);
        $this->seedPlayers($tournament, $players);

        if ($tournament->format === Tournament::FORMAT_LEAGUE) {
            foreach ($this->pairing->divisionsOf($this->tournaments->players($tournament->id)) as $divisionPlayers) {
                if (count($divisionPlayers) < 2) {
                    throw new ActionRefused('tournament.division_too_small');
                }
            }
        }
        if ($tournament->format === Tournament::FORMAT_SWISS && $tournament->roundsPlanned === 0) {
            $rounds = min(count($players) - 1, (int) ceil(log(count($players), 2)) + 1);
            $this->tournaments->updateSettings($tournament->id, ['rounds_planned' => max(1, $rounds)]);
        }

        $this->tournaments->setStatus($tournament->id, Tournament::STATUS_RUNNING, $now);
        $this->tournaments->log($tournament->id, $actorId, 'started', count($players) . ' players', $now);
        $this->tick($tournament->id, $now);
    }

    /************************************************
     * TOURNAMENT ROUNDS: START AT THE PLANNED TIME *
     ************************************************/

    /**
     * Starts a tournament at its planned time, called by the round
     * job. With too few players (or another reason not to start) it stays
     * open for players, the planned start is cleared and the log says why,
     * so the organiser can set a new date.
     */
    public function startScheduled(int $tournamentId, int $now): string
    {
        $tournament = $this->tournaments->find($tournamentId);
        if ($tournament === null || !$tournament->isOpenForRegistration() || $tournament->startsAt === null || $tournament->startsAt > $now) {
            return '';
        }
        try {
            $this->begin($tournament, null, $now);
        } catch (ActionRefused $refusal) {
            $this->tournaments->updateSettings($tournament->id, ['starts_at' => null]);
            $this->tournaments->log($tournament->id, null, 'start_failed', $refusal->languageKey, $now);

            return 'not started: ' . $refusal->languageKey;
        }

        return 'started';
    }

    /**
     * Seeds by rating, strongest first. In a League the organiser's
     * places stay; players without a division are put in, strongest at the top.
     *
     * @param list<TournamentPlayer> $players (PHPStan strict code check)
     */
    private function seedPlayers(Tournament $tournament, array $players): void
    {
        $speed = $tournament->ratingSpeed();
        $ratings = [];
        foreach ($players as $player) {
            $ratings[$player->userId] = $this->ratings->shownRating($player->userId, $speed)['rating'];
            $this->tournaments->setRating($tournament->id, $player->userId, $ratings[$player->userId]);
        }

        if ($tournament->format !== Tournament::FORMAT_LEAGUE) {
            usort($players, fn (TournamentPlayer $a, TournamentPlayer $b): int => [$ratings[$b->userId], $a->seed] <=> [$ratings[$a->userId], $b->seed]);
            foreach ($players as $index => $player) {
                $this->tournaments->setSeedAndDivision($tournament->id, $player->userId, $index + 1, 0);
            }

            return;
        }

        // --- League: keep the editor's places, fill in the rest by rating ---
        $placed = array_values(array_filter($players, fn (TournamentPlayer $player): bool => $player->division > 0));
        $unplaced = array_values(array_filter($players, fn (TournamentPlayer $player): bool => $player->division === 0));
        usort($unplaced, fn (TournamentPlayer $a, TournamentPlayer $b): int => $ratings[$b->userId] <=> $ratings[$a->userId]);
        $divisionCount = max(1, $tournament->divisions);
        $perDivision = (int) ceil(count($players) / $divisionCount);
        $sizes = array_fill(1, $divisionCount, 0);
        foreach ($placed as $player) {
            $sizes[min($divisionCount, $player->division)]++;
        }
        $newDivision = [];
        foreach ($unplaced as $player) {
            $division = 1;
            while ($division < $divisionCount && $sizes[$division] >= $perDivision) {
                $division++;
            }
            $sizes[$division]++;
            $newDivision[$player->userId] = $division;
        }
        foreach ($this->pairing->divisionsOf($players, $newDivision) as $division => $divisionPlayers) {
            foreach ($divisionPlayers as $index => $player) {
                $this->tournaments->setSeedAndDivision($tournament->id, $player->userId, $index + 1, $division);
            }
        }
    }

    /**
     * Refuses to start when two players may not play each other under the
     * school's class rule, naming them, so no round breaks later.
     *
     * @param list<TournamentPlayer> $players (PHPStan strict code check)
     */
    private function checkClassRules(array $players): void
    {
        foreach ($players as $index => $player) {
            foreach (array_slice($players, $index + 1) as $other) {
                try {
                    $this->games->checkClassRule($player->userId, $other->userId);
                } catch (PlayRefused) {
                    throw new ActionRefused('tournament.class_rule_conflict', ['first' => $player->username, 'second' => $other->username]);
                }
            }
        }
    }

    /*************************************
     * TOURNAMENT ROUNDS: DO WHAT IS DUE *
     *************************************/

    /**
     * Does what is due for one tournament: starts a paired round, decides
     * boards past their deadline, starts postponed boards, closes a finished
     * round and pairs the next, or finishes the tournament. Returns a short
     * text of what happened (for the job's log).
     */
    public function tick(int $tournamentId, int $now): string
    {
        $lockName = 'tournament_' . $tournamentId;
        if (!$this->database->acquireLock($lockName, self::LOCK_WAIT_SECONDS)) {
            return 'busy';
        }
        try {
            $done = [];
            for ($step = 0; $step < self::MOST_STEPS_PER_TICK; $step++) {
                $tournament = $this->tournaments->find($tournamentId);
                if ($tournament === null || !$tournament->isRunning() || $tournament->isPaused) {
                    break;
                }
                $action = $this->nextStep($tournament, $now);
                if ($action === '') {
                    break;
                }
                $done[] = $action;
            }

            return implode(', ', $done);
        } finally {
            $this->database->releaseLock($lockName);
        }
    }

    /** One step of tick(); returns what it did, or '' when nothing is due. */
    private function nextStep(Tournament $tournament, int $now): string
    {
        $round = $this->schedule->roundRow($tournament->id, $tournament->currentRound);

        // --- No round yet, or the last one is closed: pair the next ---
        if ($round === null || $round['state'] === 'closed') {
            if (!$this->schedule->closeCheckIn($tournament, $round, $now)) {
                return ''; // players are still checking in
            }
            if ($this->pairNextRound($tournament, $now)) {
                return 'round ' . ($tournament->currentRound + 1) . ' paired';
            }
            if ($this->hasOpenBoards($tournament->id)) {
                return $this->startPostponedBoards($tournament, $now) > 0 ? 'postponed boards started' : '';
            }
            $this->finish($tournament, $now);

            return 'finished';
        }

        // --- A paired round starts, unless the organiser wants to check it first ---
        if ($round['state'] === 'paired') {
            if ($tournament->confirmsPairings) {
                return '';
            }
            if ($this->schedule->plannedStartOf($tournament, $tournament->currentRound) > $now) {
                return ''; // waits for its planned time
            }
            $this->startRound($tournament, $tournament->currentRound, $now);

            return 'round ' . $tournament->currentRound . ' started';
        }

        // --- A running round ---
        $decided = $this->applyDeadlines($tournament, $now);
        $started = $this->startPostponedBoards($tournament, $now);
        if ($tournament->format === Tournament::FORMAT_KNOCKOUT) {
            $started += $this->addKnockoutGames($tournament, $now);
        }
        if ($this->isRoundComplete($tournament, $tournament->currentRound)) {
            $this->tournaments->closeRound($tournament->id, $tournament->currentRound, $now);
            $this->tournaments->log($tournament->id, null, 'round_closed', 'Round ' . $tournament->currentRound, $now);

            return 'round ' . $tournament->currentRound . ' closed';
        }

        return $decided + $started > 0 ? "{$decided} boards decided, {$started} games started" : '';
    }

    /**************************************
     * TOURNAMENT ROUNDS: PAIRING A ROUND *
     **************************************/

    /** Makes the boards of the next round; false when the tournament has no more rounds. */
    private function pairNextRound(Tournament $tournament, int $now): bool
    {
        $number = $tournament->currentRound + 1;
        $boards = $this->pairing->boardsOfRound($tournament, $number);
        if ($boards === null) {
            return false;
        }
        $this->tournaments->createRound($tournament->id, $number, 'paired');
        foreach ($boards as $board) {
            $pairingId = $this->tournaments->addPairing($tournament->id, $number, $board['division'], $board['board'], $board['white'], $board['black'], $board['match']);
            if ($board['bye'] !== '') {
                $this->tournaments->writeOutcome($pairingId, $board['bye'], $this->pairing->byeHalves($tournament, $board['bye']), 0);
            }
        }
        $this->tournaments->setCurrentRound($tournament->id, $number);
        $this->tournaments->log($tournament->id, null, 'round_paired', 'Round ' . $number . ': ' . count($boards) . ' boards', $now);

        return true;
    }

    /*******************************************
     * TOURNAMENT ROUNDS: START A PAIRED ROUND *
     *******************************************/

    /** Starts every board of a paired round: a real game each, or postponed for an absent player. */
    public function startRound(Tournament $tournament, int $number, int $now): void
    {
        // Round days count playable days only.
        $deadline = $tournament->isTimed() ? null : $tournament->calendar()->addPlayableDays($now, $tournament->roundDays);
        $this->tournaments->startRound($tournament->id, $number, $now, $deadline);
        $absences = $this->tournaments->absences($tournament->id);
        $players = self::playersById($this->tournaments->players($tournament->id));
        foreach ($this->tournaments->pairings($tournament->id) as $pairing) {
            if ($pairing->round === $number && $pairing->state === Pairing::STATE_WAITING) {
                $this->startBoard($tournament, $pairing, $players, $absences, $number, $now);
            }
        }
        $this->tournaments->log($tournament->id, null, 'round_started', 'Round ' . $number, $now);
    }

    /**
     * Starts one board: a forfeit when a player has withdrawn, postponed when
     * one is away (Round Robin, League), otherwise a real game.
     *
     * @param array<int, TournamentPlayer> $players (PHPStan strict code check)
     * @param array<int, list<int>> $absences (PHPStan strict code check)
     */
    private function startBoard(Tournament $tournament, Pairing $pairing, array $players, array $absences, int $round, int $now): void
    {
        if ($pairing->blackId === null) {
            return;
        }
        $white = $players[$pairing->whiteId] ?? null;
        $black = $players[$pairing->blackId] ?? null;
        $whiteGone = $white === null || !$white->isActive();
        $blackGone = $black === null || !$black->isActive();

        // --- Withdrawn players lose by forfeit ---
        if ($whiteGone || $blackGone) {
            if ($whiteGone && $blackGone) {
                $this->tournaments->writeOutcome($pairing->id, Pairing::OUTCOME_DOUBLE_FORFEIT, 0, 0);
            } elseif ($whiteGone) {
                $this->tournaments->writeOutcome($pairing->id, Pairing::OUTCOME_BLACK_FORFEIT_WIN, 0, 2);
            } else {
                $this->tournaments->writeOutcome($pairing->id, Pairing::OUTCOME_WHITE_FORFEIT_WIN, 2, 0);
            }

            return;
        }

        // --- Someone is away: the board waits for them ---
        $isAway = in_array($round, $absences[$pairing->whiteId] ?? [], true) || in_array($round, $absences[$pairing->blackId] ?? [], true);
        if ($isAway && $tournament->hasFixedTables()) {
            $this->tournaments->setPairingState($pairing->id, Pairing::STATE_POSTPONED);

            return;
        }

        $this->startGameFor($tournament, $pairing, $white, $black, $now);
    }

    /************************************************
     * TOURNAMENT ROUNDS: START THE GAME OF A BOARD *
     ************************************************/

    /** Starts the game of a board; a computer's games are never rated. */
    public function startGameFor(Tournament $tournament, Pairing $pairing, TournamentPlayer $white, TournamentPlayer $black, int $now): void
    {
        $isRated = $tournament->isRated && !$white->isComputer && !$black->isComputer;
        try {
            $gameId = $this->games->startForTournament(
                $pairing->whiteId,
                (int) $pairing->blackId,
                $tournament->daysPerMove,
                $isRated,
                $now,
                $tournament->isTimed() ? $tournament->timeControl : null,
            );
        } catch (PlayRefused $refusal) {
            // Left waiting; the organiser sees it and can decide the board.
            $this->tournaments->log($tournament->id, null, 'game_not_started', 'Board ' . $pairing->board . ': ' . $refusal->languageKey, $now);

            return;
        }
        $deadline = $tournament->isTimed() ? null : $tournament->calendar()->addPlayableDays($now, $tournament->roundDays);
        $this->tournaments->setPairingGame($pairing->id, $gameId, $deadline);
    }

    /**
     * Starts postponed boards whose players are both back: any board
     * of an earlier round, as soon as neither player is away this round.
     */
    private function startPostponedBoards(Tournament $tournament, int $now): int
    {
        $absences = $this->tournaments->absences($tournament->id);
        $players = self::playersById($this->tournaments->players($tournament->id));
        $round = $tournament->currentRound;
        $started = 0;
        foreach ($this->tournaments->pairings($tournament->id) as $pairing) {
            if ($pairing->state !== Pairing::STATE_POSTPONED || $pairing->blackId === null) {
                continue;
            }
            $stillAway = in_array($round, $absences[$pairing->whiteId] ?? [], true) || in_array($round, $absences[$pairing->blackId] ?? [], true);
            if ($stillAway) {
                continue;
            }
            $this->tournaments->setPairingState($pairing->id, Pairing::STATE_WAITING);
            $this->startBoard($tournament, $this->tournaments->findPairing($pairing->id) ?? $pairing, $players, $absences, $round, $now);
            $started++;
        }

        return $started;
    }

    /*****************************************************
     * TOURNAMENT ROUNDS: DEADLINES AND THE FORFEIT RULE *
     *****************************************************/

    /** Decides the boards past their deadline by the tournament's forfeit rule; returns how many. */
    private function applyDeadlines(Tournament $tournament, int $now): int
    {
        if ($tournament->forfeitRule === self::FORFEIT_ORGANISER) {
            return 0;
        }
        $decided = 0;
        foreach ($this->tournaments->pairings($tournament->id) as $pairing) {
            if ($pairing->deadlineAt === null || $pairing->deadlineAt > $now) {
                continue;
            }
            if ($pairing->state === Pairing::STATE_PLAYING && $pairing->gameId !== null) {
                $decided += $this->forfeitByRule($tournament->forfeitRule, $pairing->gameId, $now, $tournament->forfeitsRated) ? 1 : 0;
            } elseif ($pairing->needsOrganiser()) {
                // An aborted game nobody replayed: nobody played, nobody scores.
                $this->tournaments->writeOutcome($pairing->id, Pairing::OUTCOME_DOUBLE_FORFEIT, 0, 0);
                $decided++;
            }
        }

        return $decided;
    }

    /*****************************************************
     * TOURNAMENT ROUNDS: END A GAME BY THE FORFEIT RULE *
     *****************************************************/

    /**
     * Ends one running game by the rule through GameEndings::end: nobody
     * moved -> double forfeit (never rated); otherwise the player to move
     * loses (loss on time) or it is a draw. Unrated unless the tournament's
     * rule option says forfeits are rated.
     */
    public function forfeitByRule(string $rule, int $gameId, int $now, bool $isRated = false): bool
    {
        $game = $this->gameRecords->find($gameId);
        if ($game === null || !$game->isRunning()) {
            return false;
        }
        if ($game->ply === 0) {
            return $this->endings->end($gameId, Game::RESULT_ABORTED, TournamentResults::REASON_NO_MOVES, $now, false);
        }
        if ($rule === self::FORFEIT_DRAW) {
            return $this->endings->end($gameId, Game::RESULT_DRAW, TournamentResults::REASON_ROUND_DEADLINE, $now, $isRated);
        }
        $result = $game->sideToMove() === Position::WHITE ? Game::RESULT_BLACK_WON : Game::RESULT_WHITE_WON;

        return $this->endings->end($gameId, $result, TournamentResults::REASON_ROUND_DEADLINE, $now, $isRated);
    }

    /****************************************************
     * TOURNAMENT ROUNDS: CLOSING A ROUND AND FINISHING *
     ****************************************************/

    /**
     * A round is complete when no board of it is waiting, playing or waiting
     * for the organiser. Postponed boards do not hold the round up; they
     * are played later. A knockout round also needs every match decided.
     */
    private function isRoundComplete(Tournament $tournament, int $number): bool
    {
        foreach ($this->tournaments->pairings($tournament->id) as $pairing) {
            if ($pairing->round !== $number) {
                continue;
            }
            if ($pairing->state === Pairing::STATE_WAITING || $pairing->state === Pairing::STATE_PLAYING || $pairing->needsOrganiser()) {
                return false;
            }
        }
        if ($tournament->format === Tournament::FORMAT_KNOCKOUT) {
            foreach ($this->pairing->knockoutResults($tournament, $number, $this->seeds($tournament->id)) as $match) {
                if (!$match['decided']) {
                    return false;
                }
            }
        }

        return true;
    }

    /** True while any board of the tournament still has to be played or decided. */
    private function hasOpenBoards(int $tournamentId): bool
    {
        foreach ($this->tournaments->pairings($tournamentId) as $pairing) {
            if (in_array($pairing->state, [Pairing::STATE_WAITING, Pairing::STATE_PLAYING, Pairing::STATE_POSTPONED], true) || $pairing->needsOrganiser()) {
                return true;
            }
        }

        return false;
    }

    private function finish(Tournament $tournament, int $now): void
    {
        $this->tournaments->setStatus($tournament->id, Tournament::STATUS_FINISHED, $now);
        $this->tournaments->log($tournament->id, null, 'finished', '', $now);
    }

    /***************************************
     * TOURNAMENT ROUNDS: KNOCKOUT MATCHES *
     ***************************************/

    /**
     * Adds the second game, or the armageddon game, to matches that need
     * one, and starts it at once. Game 2 swaps the colours; in armageddon
     * the higher seed takes Black, with draw odds.
     */
    private function addKnockoutGames(Tournament $tournament, int $now): int
    {
        $seedOf = $this->seeds($tournament->id);
        $players = self::playersById($this->tournaments->players($tournament->id));
        $round = $tournament->currentRound;
        $added = 0;
        foreach ($this->pairing->knockoutResults($tournament, $round, $seedOf) as $match) {
            if ($match['needs'] === '') {
                continue;
            }
            $boards = array_values(array_filter($this->tournaments->pairings($tournament->id), fn (Pairing $pairing): bool => $pairing->round === $round && $pairing->matchNumber === $match['match']));
            $first = $boards[0];
            $higher = ($seedOf[$first->whiteId] ?? 0) <= ($seedOf[(int) $first->blackId] ?? 0) ? $first->whiteId : (int) $first->blackId;
            $lower = $higher === $first->whiteId ? (int) $first->blackId : $first->whiteId;
            $isArmageddon = $match['needs'] === 'armageddon';
            // Armageddon: Black has draw odds; by default the higher seed gets Black (a rule option).
            $armageddonColours = $tournament->armageddonHigherSeedBlack ? [$lower, $higher] : [$higher, $lower];
            [$whiteId, $blackId] = $isArmageddon ? $armageddonColours : [$first->blackId ?? $lower, $first->whiteId];
            $pairingId = $this->tournaments->addPairing($tournament->id, $round, 0, $first->board, (int) $whiteId, $blackId, $match['match'], count($boards) + 1, $isArmageddon);
            $pairing = $this->tournaments->findPairing($pairingId);
            if ($pairing !== null && isset($players[(int) $whiteId], $players[$blackId])) {
                $this->startGameFor($tournament, $pairing, $players[(int) $whiteId], $players[$blackId], $now);
                $added++;
            }
        }

        return $added;
    }

    /*******************************************
     * TOURNAMENT ROUNDS: CONFIRM THE PAIRINGS *
     *******************************************/

    /** The organiser has checked the pairings and starts the round (confirm pairings). */
    public function startPairedRound(Tournament $tournament, User $manager, int $now): void
    {
        $this->checkManager($tournament, $manager);
        $round = $this->schedule->roundRow($tournament->id, $tournament->currentRound);
        if ($round === null || $round['state'] !== 'paired') {
            throw new ActionRefused('tournament.no_paired_round');
        }
        $this->startRound($tournament, $tournament->currentRound, $now);
        $this->tournaments->log($tournament->id, $manager->id, 'round_confirmed', 'Round ' . $tournament->currentRound, $now);
    }

    /*****************************************
     * TOURNAMENT ROUNDS: PAIR A ROUND AGAIN *
     *****************************************/

    /** Pairs a round again that has not started yet (re-pair an unstarted round). */
    public function repairRound(Tournament $tournament, User $manager, int $now): void
    {
        $this->checkManager($tournament, $manager);
        $round = $this->schedule->roundRow($tournament->id, $tournament->currentRound);
        if ($round === null || $round['state'] !== 'paired') {
            throw new ActionRefused('tournament.no_paired_round');
        }
        $this->tournaments->deleteRound($tournament->id, $tournament->currentRound);
        $this->tournaments->setCurrentRound($tournament->id, $tournament->currentRound - 1);
        $this->tournaments->log($tournament->id, $manager->id, 'round_repaired', 'Round ' . $tournament->currentRound, $now);
        $fresh = $this->tournaments->find($tournament->id);
        if ($fresh !== null) {
            $this->pairNextRound($fresh, $now);
        }
    }

    /******************************************
     * TOURNAMENT ROUNDS: CLOSE THE ROUND NOW *
     ******************************************/

    /**
     * The organiser closes the round now: every board still running is
     * decided by the forfeit rule, as at the deadline. With the rule
     * "organiser decides", they decide each board in TournamentDesk instead.
     */
    public function closeRoundNow(Tournament $tournament, User $manager, int $now): void
    {
        $this->checkManager($tournament, $manager);
        if ($tournament->forfeitRule === self::FORFEIT_ORGANISER) {
            throw new ActionRefused('tournament.decide_each_board');
        }
        foreach ($this->tournaments->pairings($tournament->id) as $pairing) {
            if ($pairing->round === $tournament->currentRound && $pairing->state === Pairing::STATE_PLAYING && $pairing->gameId !== null) {
                $this->forfeitByRule($tournament->forfeitRule, $pairing->gameId, $now, $tournament->forfeitsRated);
            }
        }
        $this->tournaments->log($tournament->id, $manager->id, 'round_closed_by_organiser', 'Round ' . $tournament->currentRound, $now);
        $this->tick($tournament->id, $now);
    }

    /******************************
     * TOURNAMENT ROUNDS: HELPERS *
     ******************************/

    private function checkManager(Tournament $tournament, User $user): void
    {
        if (!$this->access->mayManage($tournament, $user)) {
            throw new ActionRefused('tournament.not_allowed');
        }
    }

    /** @return array<int, int> user id => seed (PHPStan strict code check) */
    private function seeds(int $tournamentId): array
    {
        $seeds = [];
        foreach ($this->tournaments->players($tournamentId) as $player) {
            $seeds[$player->userId] = $player->seed;
        }

        return $seeds;
    }

    /**
     * @param list<TournamentPlayer> $players (PHPStan strict code check)
     * @return array<int, TournamentPlayer> (PHPStan strict code check)
     */
    private static function playersById(array $players): array
    {
        $byId = [];
        foreach ($players as $player) {
            $byId[$player->userId] = $player;
        }

        return $byId;
    }
}
