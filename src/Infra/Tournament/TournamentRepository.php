<?php

/*************************
 * THE TOURNAMENT TABLES *
 *************************/

declare(strict_types=1);

namespace PhpChess\Infra\Tournament;

use PhpChess\Domain\Tournament\Pairing;
use PhpChess\Domain\Tournament\PlayerQuery;
use PhpChess\Domain\Tournament\Tournament;
use PhpChess\Domain\Tournament\TournamentCalendar;
use PhpChess\Domain\Tournament\TournamentPlayer;
use PhpChess\Infra\Repository;

/**
 * Used by the services of Domain/Tournament, the tournament pages and the
 * round job. All SQL for the tournament tables is here: tournaments,
 * tournament_organisers, tournament_players, tournament_rounds,
 * tournament_pairings, tournament_absences, tournament_disputes,
 * tournament_log, tournament_check_ins and tournament_reminders; also the two
 * tournament columns of users (can_organise and guest_tournament_id).
 *
 * Plain reads and writes with prepared statements; the rules live in the
 * services. A pairing's score is written only by TournamentResults (from a
 * game's result) and the round services (byes and forfeits).
 */
final class TournamentRepository extends Repository
{
    /** The tournament columns, in the order fromRow() reads them. */
    private const string TOURNAMENT_COLUMNS = 'id, name, description, format, status, is_paused, registration, invite_token, max_players,'
        . ' pace, days_per_move, time_control, round_days, rounds_planned, double_round, knockout_games, third_place, is_rated,'
        . ' allow_computers, confirm_pairings, forfeit_rule, bye_halves, absence_bye_halves, tie_breaks, divisions, promote_count,'
        . ' relegate_count, season, previous_season_id, current_round, created_by, created_at, started_at, finished_at,'
        . ' starts_at, round_gap_days, rest_weekdays, blocked_dates, early_rounds, forfeits_rated, armageddon_higher_black,'
        . ' withdrawal_removes, check_in_minutes';

    /** The settings an organiser may change, with their column names (fixed text, never from input). */
    public const array SETTING_COLUMNS = [
        'name', 'description', 'format', 'registration', 'max_players', 'pace', 'days_per_move', 'time_control', 'round_days',
        'rounds_planned', 'double_round', 'knockout_games', 'third_place', 'is_rated', 'allow_computers', 'confirm_pairings',
        'forfeit_rule', 'bye_halves', 'absence_bye_halves', 'tie_breaks', 'divisions', 'promote_count', 'relegate_count',
        // Migration 13: calendar and rule options.
        'starts_at', 'round_gap_days', 'rest_weekdays', 'blocked_dates', 'early_rounds', 'forfeits_rated',
        'armageddon_higher_black', 'withdrawal_removes', 'check_in_minutes',
    ];

    private const string PAIRING_COLUMNS = 'id, tournament_id, round, division, board, match_number, game_number, is_armageddon,'
        . ' white_id, black_id, game_id, state, outcome, white_halves, black_halves, deadline_at';

    /** Members found at most by one query; the page says when there are more. */
    public const int MOST_FOUND = 5000;

    /******************************************
     * TOURNAMENT TABLES: CREATE A TOURNAMENT *
     ******************************************/

    /**
     * Creates a tournament from its settings and returns its id.
     *
     * @param array<string, string|int|bool|null> $settings  keys from SETTING_COLUMNS (PHPStan strict code check)
     */
    public function create(array $settings, int $createdBy, int $season, ?int $previousSeasonId, int $now): int
    {
        $columns = [];
        $values = [];
        foreach (self::SETTING_COLUMNS as $column) {
            if (array_key_exists($column, $settings)) {
                $columns[] = $column;
                $values[] = self::settingValue($column, $settings[$column]);
            }
        }
        $columns = [...$columns, 'season', 'previous_season_id', 'created_by', 'created_at'];
        $values = [...$values, $season, $previousSeasonId, $createdBy, self::dateTime($now)];
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $this->database->run(
            'INSERT INTO ' . $this->table('tournaments') . ' (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')',
            $values,
        );

        return $this->database->lastInsertId();
    }

    /********************************************
     * TOURNAMENT TABLES: SAVE CHANGED SETTINGS *
     ********************************************/

    /**
     * Saves changed settings. Only columns from SETTING_COLUMNS are written.
     *
     * @param array<string, string|int|bool|null> $settings (PHPStan strict code check)
     */
    public function updateSettings(int $tournamentId, array $settings): void
    {
        $assignments = [];
        $values = [];
        foreach (self::SETTING_COLUMNS as $column) {
            if (array_key_exists($column, $settings)) {
                $assignments[] = $column . ' = ?';
                $values[] = self::settingValue($column, $settings[$column]);
            }
        }
        if ($assignments === []) {
            return;
        }
        $values[] = $tournamentId;
        $this->database->run('UPDATE ' . $this->table('tournaments') . ' SET ' . implode(', ', $assignments) . ' WHERE id = ?', $values);
    }

    /****************************************
     * TOURNAMENT TABLES: FIND A TOURNAMENT *
     ****************************************/

    /**
     * The tournament with this id, or null.
     */
    public function find(int $tournamentId): ?Tournament
    {
        $row = $this->database->fetchRow('SELECT ' . self::TOURNAMENT_COLUMNS . ' FROM ' . $this->table('tournaments') . ' WHERE id = ?', [$tournamentId]);

        return $row === null ? null : self::tournamentFrom($row);
    }

    /***********************************************
     * TOURNAMENT TABLES: FIND BY INVITATION TOKEN *
     ***********************************************/

    /**
     * The tournament whose invitation link has this token, or null.
     */
    public function findByInviteToken(string $token): ?Tournament
    {
        $row = $this->database->fetchRow('SELECT ' . self::TOURNAMENT_COLUMNS . ' FROM ' . $this->table('tournaments') . ' WHERE invite_token = ?', [$token]);

        return $row === null ? null : self::tournamentFrom($row);
    }

    /************************************
     * TOURNAMENT TABLES: LIST BY STATE *
     ************************************/

    /**
     * Tournaments with one of the given states, newest first.
     *
     * @param list<string> $statuses (PHPStan strict code check)
     * @return list<Tournament> (PHPStan strict code check)
     */
    public function listByStatus(array $statuses, int $limit = 100): array
    {
        if ($statuses === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($statuses), '?'));
        $rows = $this->database->fetchAll(
            'SELECT ' . self::TOURNAMENT_COLUMNS . ' FROM ' . $this->table('tournaments')
            . ' WHERE status IN (' . $placeholders . ') ORDER BY id DESC LIMIT ' . max(1, min(1000, $limit)),
            $statuses,
        );

        return array_map(fn (array $row): Tournament => self::tournamentFrom($row), $rows);
    }

    /***********************************
     * TOURNAMENT TABLES: DUE TO START *
     ***********************************/

    /**
     * The ids of tournaments still open for players whose planned start has
     * come.
     *
     * @return list<int> (PHPStan strict code check)
     */
    public function scheduledToStartIds(int $now): array
    {
        $ids = [];
        foreach ($this->database->fetchAll(
            'SELECT id FROM ' . $this->table('tournaments') . ' WHERE status = ? AND starts_at IS NOT NULL AND starts_at <= ? ORDER BY id',
            [Tournament::STATUS_REGISTRATION, self::dateTime($now)],
        ) as $row) {
            $ids[] = self::intOf($row['id']);
        }

        return $ids;
    }

    /*********************************************
     * TOURNAMENT TABLES: RUNNING AND NOT PAUSED *
     *********************************************/

    /**
     * The ids of the running tournaments that are not paused, for the round
     * job.
     *
     * @return list<int> (PHPStan strict code check)
     */
    public function runningTournamentIds(): array
    {
        $rows = $this->database->fetchAll('SELECT id FROM ' . $this->table('tournaments') . " WHERE status = 'running' AND is_paused = 0 ORDER BY id");

        return array_map(fn (array $row): int => self::intOf($row['id']), $rows);
    }

    /************************************
     * TOURNAMENT TABLES: SET THE STATE *
     ************************************/

    /**
     * Sets the tournament's state; running notes the start time, finished or
     * cancelled the end time.
     */
    public function setStatus(int $tournamentId, string $status, int $now): void
    {
        $timeColumn = match ($status) {
            Tournament::STATUS_RUNNING => 'started_at',
            Tournament::STATUS_FINISHED, Tournament::STATUS_CANCELLED => 'finished_at',
            default => null,
        };
        if ($timeColumn === null) {
            $this->database->run('UPDATE ' . $this->table('tournaments') . ' SET status = ? WHERE id = ?', [$status, $tournamentId]);

            return;
        }
        $this->database->run(
            'UPDATE ' . $this->table('tournaments') . ' SET status = ?, ' . $timeColumn . ' = ? WHERE id = ?',
            [$status, self::dateTime($now), $tournamentId],
        );
    }

    /*********************************
     * TOURNAMENT TABLES: SET PAUSED *
     *********************************/

    /**
     * Marks the tournament paused or not.
     */
    public function setPaused(int $tournamentId, bool $isPaused): void
    {
        $this->database->run('UPDATE ' . $this->table('tournaments') . ' SET is_paused = ? WHERE id = ?', [$isPaused ? 1 : 0, $tournamentId]);
    }

    /********************************************
     * TOURNAMENT TABLES: SET THE CURRENT ROUND *
     ********************************************/

    /**
     * Notes which round the tournament is in.
     */
    public function setCurrentRound(int $tournamentId, int $round): void
    {
        $this->database->run('UPDATE ' . $this->table('tournaments') . ' SET current_round = ? WHERE id = ?', [$round, $tournamentId]);
    }

    /***********************************************
     * TOURNAMENT TABLES: SET THE INVITATION TOKEN *
     ***********************************************/

    /**
     * Saves the invitation link's token; null takes the link away.
     */
    public function setInviteToken(int $tournamentId, ?string $token): void
    {
        $this->database->run('UPDATE ' . $this->table('tournaments') . ' SET invite_token = ? WHERE id = ?', [$token, $tournamentId]);
    }

    /**************************************
     * TOURNAMENT TABLES: THE NEXT SEASON *
     **************************************/

    /** The next season of a League, if one was made already. */
    public function nextSeasonId(int $tournamentId): ?int
    {
        return self::intOrNull($this->database->fetchValue('SELECT id FROM ' . $this->table('tournaments') . ' WHERE previous_season_id = ?', [$tournamentId]));
    }

    /***************************************
     * TOURNAMENT TABLES: ADD AN ORGANISER *
     ***************************************/

    /**
     * Adds a co-organiser; adding one twice changes nothing.
     */
    public function addOrganiser(int $tournamentId, int $userId): void
    {
        $this->database->run('INSERT IGNORE INTO ' . $this->table('tournament_organisers') . ' (tournament_id, user_id) VALUES (?, ?)', [$tournamentId, $userId]);
    }

    /******************************************
     * TOURNAMENT TABLES: REMOVE AN ORGANISER *
     ******************************************/

    /**
     * Takes a co-organiser off the tournament.
     */
    public function removeOrganiser(int $tournamentId, int $userId): void
    {
        $this->database->run('DELETE FROM ' . $this->table('tournament_organisers') . ' WHERE tournament_id = ? AND user_id = ?', [$tournamentId, $userId]);
    }

    /************************************
     * TOURNAMENT TABLES: ORGANISER IDS *
     ************************************/

    /**
     * The user ids of the co-organisers (the creator is in the tournaments
     * table).
     *
     * @return list<int> (PHPStan strict code check)
     */
    public function organiserIds(int $tournamentId): array
    {
        $rows = $this->database->fetchAll('SELECT user_id FROM ' . $this->table('tournament_organisers') . ' WHERE tournament_id = ? ORDER BY user_id', [$tournamentId]);

        return array_map(fn (array $row): int => self::intOf($row['user_id']), $rows);
    }

    /***********************************
     * TOURNAMENT TABLES: ADD A PLAYER *
     ***********************************/

    /**
     * Puts a member on the player list with seed, division, rating and the
     * round they joined in.
     */
    public function addPlayer(int $tournamentId, int $userId, int $seed, int $division, int $rating, int $joinedRound, int $now): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('tournament_players')
            . ' (tournament_id, user_id, state, seed, division, rating, joined_round, joined_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$tournamentId, $userId, TournamentPlayer::STATE_ACTIVE, $seed, $division, $rating, $joinedRound, self::dateTime($now)],
        );
    }

    /**************************************
     * TOURNAMENT TABLES: REMOVE A PLAYER *
     **************************************/

    /**
     * Takes a player off the list.
     */
    public function removePlayer(int $tournamentId, int $userId): void
    {
        $this->database->run('DELETE FROM ' . $this->table('tournament_players') . ' WHERE tournament_id = ? AND user_id = ?', [$tournamentId, $userId]);
    }

    /***********************************
     * TOURNAMENT TABLES: EVERY PLAYER *
     ***********************************/

    /**
     * Every player of a tournament, by seed (then name).
     *
     * @return list<TournamentPlayer> (PHPStan strict code check)
     */
    public function players(int $tournamentId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT p.tournament_id, p.user_id, u.username, p.state, p.seed, p.division, p.rating, p.joined_round, p.withdrawn_round,'
            . ' u.computer_player_id, u.guest_tournament_id'
            . ' FROM ' . $this->table('tournament_players') . ' p JOIN ' . $this->table('users') . ' u ON u.id = p.user_id'
            . ' WHERE p.tournament_id = ? ORDER BY p.division, p.seed, u.username',
            [$tournamentId],
        );

        return array_map(fn (array $row): TournamentPlayer => new TournamentPlayer(
            self::intOf($row['tournament_id']),
            self::intOf($row['user_id']),
            self::textOf($row['username']),
            self::textOf($row['state']),
            self::intOf($row['seed']),
            self::intOf($row['division']),
            self::intOf($row['rating']),
            self::intOf($row['joined_round']),
            self::intOrNull($row['withdrawn_round']),
            $row['computer_player_id'] !== null,
            $row['guest_tournament_id'] !== null,
        ), $rows);
    }

    /********************************************
     * TOURNAMENT TABLES: SET SEED AND DIVISION *
     ********************************************/

    /**
     * Saves a player's seed and division (at the start, or from the League
     * editor).
     */
    public function setSeedAndDivision(int $tournamentId, int $userId, int $seed, int $division): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_players') . ' SET seed = ?, division = ? WHERE tournament_id = ? AND user_id = ?',
            [$seed, $division, $tournamentId, $userId],
        );
    }

    /*************************************
     * TOURNAMENT TABLES: SET THE RATING *
     *************************************/

    /**
     * Saves the rating a player had at the start.
     */
    public function setRating(int $tournamentId, int $userId, int $rating): void
    {
        $this->database->run('UPDATE ' . $this->table('tournament_players') . ' SET rating = ? WHERE tournament_id = ? AND user_id = ?', [$rating, $tournamentId, $userId]);
    }

    /*************************************
     * TOURNAMENT TABLES: MARK WITHDRAWN *
     *************************************/

    /** Marks a player as withdrawn or removed (TournamentPlayer::STATE_*), from a round on. */
    public function markWithdrawn(int $tournamentId, int $userId, int $round, string $state): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_players') . ' SET state = ?, withdrawn_round = ? WHERE tournament_id = ? AND user_id = ?',
            [$state, $round, $tournamentId, $userId],
        );
    }

    /***************************************
     * TOURNAMENT TABLES: REPLACE A PLAYER *
     ***************************************/

    /**
     * Puts a new player in the place of another: in the player list and in
     * every pairing that has no game yet (replacement).
     */
    public function replacePlayer(int $tournamentId, int $oldUserId, int $newUserId): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_players') . ' SET user_id = ?, state = ?, withdrawn_round = NULL WHERE tournament_id = ? AND user_id = ?',
            [$newUserId, TournamentPlayer::STATE_ACTIVE, $tournamentId, $oldUserId],
        );
        foreach (['white_id', 'black_id'] as $column) {
            $this->database->run(
                'UPDATE ' . $this->table('tournament_pairings') . ' SET ' . $column . ' = ? WHERE tournament_id = ? AND ' . $column . ' = ? AND game_id IS NULL',
                [$newUserId, $tournamentId, $oldUserId],
            );
        }
    }

    /**********************************************
     * TOURNAMENT TABLES: TOURNAMENTS OF A MEMBER *
     **********************************************/

    /**
     * The tournaments a user plays in or organises, newest first.
     *
     * @return list<int> (PHPStan strict code check)
     */
    public function tournamentIdsOf(int $userId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT tournament_id FROM ' . $this->table('tournament_players') . ' WHERE user_id = ?'
            . ' UNION SELECT tournament_id FROM ' . $this->table('tournament_organisers') . ' WHERE user_id = ?'
            . ' UNION SELECT id FROM ' . $this->table('tournaments') . ' WHERE created_by = ?'
            . ' ORDER BY 1 DESC',
            [$userId, $userId, $userId],
        );

        return array_map(fn (array $row): int => self::intOf($row['tournament_id']), $rows);
    }

    /*************************************
     * TOURNAMENT TABLES: CREATE A ROUND *
     *************************************/

    /**
     * Makes a round row with its first state ("paired" or "running").
     */
    public function createRound(int $tournamentId, int $number, string $state): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('tournament_rounds') . ' (tournament_id, number, state) VALUES (?, ?, ?)',
            [$tournamentId, $number, $state],
        );
    }

    /*************************************
     * TOURNAMENT TABLES: DELETE A ROUND *
     *************************************/

    /**
     * Deletes a round that has not started, with its boards that have no game.
     */
    public function deleteRound(int $tournamentId, int $number): void
    {
        $this->database->run('DELETE FROM ' . $this->table('tournament_pairings') . ' WHERE tournament_id = ? AND round = ? AND game_id IS NULL', [$tournamentId, $number]);
        $this->database->run('DELETE FROM ' . $this->table('tournament_rounds') . ' WHERE tournament_id = ? AND number = ?', [$tournamentId, $number]);
    }

    /************************************
     * TOURNAMENT TABLES: START A ROUND *
     ************************************/

    /**
     * Marks a round running, with its start time and deadline (null for timed
     * play).
     */
    public function startRound(int $tournamentId, int $number, int $now, ?int $deadline): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_rounds') . " SET state = 'running', started_at = ?, deadline_at = ? WHERE tournament_id = ? AND number = ?",
            [self::dateTime($now), $deadline === null ? null : self::dateTime($deadline), $tournamentId, $number],
        );
    }

    /************************************
     * TOURNAMENT TABLES: CLOSE A ROUND *
     ************************************/

    /**
     * Marks a round closed, with the time.
     */
    public function closeRound(int $tournamentId, int $number, int $now): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_rounds') . " SET state = 'closed', closed_at = ? WHERE tournament_id = ? AND number = ?",
            [self::dateTime($now), $tournamentId, $number],
        );
    }

    /**********************************
     * TOURNAMENT TABLES: EVERY ROUND *
     **********************************/

    /**
     * The rounds of a tournament.
     *
     * @return list<array{number: int, state: string, startedAt: ?int, deadlineAt: ?int, closedAt: ?int}> (PHPStan strict code check)
     */
    public function rounds(int $tournamentId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT number, state, started_at, deadline_at, closed_at FROM ' . $this->table('tournament_rounds') . ' WHERE tournament_id = ? ORDER BY number',
            [$tournamentId],
        );

        return array_map(fn (array $row): array => [
            'number' => self::intOf($row['number']),
            'state' => self::textOf($row['state']),
            'startedAt' => self::timestampOrNull($row['started_at']),
            'deadlineAt' => self::timestampOrNull($row['deadline_at']),
            'closedAt' => self::timestampOrNull($row['closed_at']),
        ], $rows);
    }

    /**********************************
     * TOURNAMENT TABLES: ADD A BOARD *
     **********************************/

    /**
     * Adds one board (or a bye, with no Black player) to a round and returns
     * its id.
     */
    public function addPairing(int $tournamentId, int $round, int $division, int $board, int $whiteId, ?int $blackId, int $matchNumber = 0, int $gameNumber = 1, bool $isArmageddon = false): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('tournament_pairings')
            . ' (tournament_id, round, division, board, match_number, game_number, is_armageddon, white_id, black_id, state)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$tournamentId, $round, $division, $board, $matchNumber, $gameNumber, $isArmageddon ? 1 : 0, $whiteId, $blackId, Pairing::STATE_WAITING],
        );

        return $this->database->lastInsertId();
    }

    /**********************************
     * TOURNAMENT TABLES: EVERY BOARD *
     **********************************/

    /**
     * Every board of a tournament, round by round.
     *
     * @return list<Pairing> (PHPStan strict code check)
     */
    public function pairings(int $tournamentId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT ' . self::PAIRING_COLUMNS . ' FROM ' . $this->table('tournament_pairings')
            . ' WHERE tournament_id = ? ORDER BY round, division, match_number, game_number, board',
            [$tournamentId],
        );

        return array_map(fn (array $row): Pairing => self::pairingFrom($row), $rows);
    }

    /***********************************
     * TOURNAMENT TABLES: FIND A BOARD *
     ***********************************/

    /**
     * The board with this id, or null.
     */
    public function findPairing(int $pairingId): ?Pairing
    {
        $row = $this->database->fetchRow('SELECT ' . self::PAIRING_COLUMNS . ' FROM ' . $this->table('tournament_pairings') . ' WHERE id = ?', [$pairingId]);

        return $row === null ? null : self::pairingFrom($row);
    }

    /***********************************************
     * TOURNAMENT TABLES: FIND THE BOARD OF A GAME *
     ***********************************************/

    /**
     * The board a game is played on, or null.
     */
    public function findPairingByGame(int $gameId): ?Pairing
    {
        $row = $this->database->fetchRow('SELECT ' . self::PAIRING_COLUMNS . ' FROM ' . $this->table('tournament_pairings') . ' WHERE game_id = ?', [$gameId]);

        return $row === null ? null : self::pairingFrom($row);
    }

    /***********************************************
     * TOURNAMENT TABLES: LINK A BOARD TO ITS GAME *
     ***********************************************/

    /**
     * Puts a board in play with its game and deadline; the score starts again
     * at nothing.
     */
    public function setPairingGame(int $pairingId, int $gameId, ?int $deadline): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_pairings') . ' SET game_id = ?, state = ?, outcome = ?, white_halves = 0, black_halves = 0, deadline_at = ? WHERE id = ?',
            [$gameId, Pairing::STATE_PLAYING, '', $deadline === null ? null : self::dateTime($deadline), $pairingId],
        );
    }

    /****************************************
     * TOURNAMENT TABLES: WRITE THE OUTCOME *
     ****************************************/

    /** Writes how a board was decided and its score in half points. */
    public function writeOutcome(int $pairingId, string $outcome, int $whiteHalves, int $blackHalves): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_pairings') . ' SET state = ?, outcome = ?, white_halves = ?, black_halves = ? WHERE id = ?',
            [Pairing::STATE_DONE, $outcome, $whiteHalves, $blackHalves, $pairingId],
        );
    }

    /******************************************
     * TOURNAMENT TABLES: SET A BOARD'S STATE *
     ******************************************/

    /**
     * Sets a board's state (waiting, playing, postponed, done or void).
     */
    public function setPairingState(int $pairingId, string $state): void
    {
        $this->database->run('UPDATE ' . $this->table('tournament_pairings') . ' SET state = ? WHERE id = ?', [$state, $pairingId]);
    }

    /*********************************************
     * TOURNAMENT TABLES: SET A BOARD'S DEADLINE *
     *********************************************/

    /**
     * Moves a board's deadline; null for none.
     */
    public function setPairingDeadline(int $pairingId, ?int $deadline): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_pairings') . ' SET deadline_at = ? WHERE id = ?',
            [$deadline === null ? null : self::dateTime($deadline), $pairingId],
        );
    }

    /*************************************************
     * TOURNAMENT TABLES: RESET A BOARD FOR A REPLAY *
     *************************************************/

    /** Takes a pairing back to "waiting" with no game, for a replay. */
    public function resetPairing(int $pairingId): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_pairings') . ' SET game_id = NULL, state = ?, outcome = ?, white_halves = 0, black_halves = 0 WHERE id = ?',
            [Pairing::STATE_WAITING, '', $pairingId],
        );
    }

    /***********************************************
     * TOURNAMENT TABLES: THE TOURNAMENT OF A GAME *
     ***********************************************/

    /**
     * The tournament a game belongs to, or null. Used by the game pages for
     * watching and by GameEndings::end() through TournamentResults. Before
     * migration 12 has run the table does not exist; then no game belongs
     * to a tournament, and the game pages keep working.
     */
    public function tournamentIdOfGame(int $gameId): ?int
    {
        try {
            return self::intOrNull($this->database->fetchValue('SELECT tournament_id FROM ' . $this->table('tournament_pairings') . ' WHERE game_id = ?', [$gameId]));
        } catch (\PDOException) {
            return null;
        }
    }

    /*************************************
     * TOURNAMENT TABLES: ADD AN ABSENCE *
     *************************************/

    /**
     * Notes that a player will be away in a round; noting it twice changes
     * nothing.
     */
    public function addAbsence(int $tournamentId, int $userId, int $round): void
    {
        $this->database->run('INSERT IGNORE INTO ' . $this->table('tournament_absences') . ' (tournament_id, user_id, round) VALUES (?, ?, ?)', [$tournamentId, $userId, $round]);
    }

    /****************************************
     * TOURNAMENT TABLES: REMOVE AN ABSENCE *
     ****************************************/

    /**
     * The player will play in that round after all.
     */
    public function removeAbsence(int $tournamentId, int $userId, int $round): void
    {
        $this->database->run('DELETE FROM ' . $this->table('tournament_absences') . ' WHERE tournament_id = ? AND user_id = ? AND round = ?', [$tournamentId, $userId, $round]);
    }

    /************************************
     * TOURNAMENT TABLES: EVERY ABSENCE *
     ************************************/

    /**
     * user id => list of rounds they will miss.
     *
     * @return array<int, list<int>> (PHPStan strict code check)
     */
    public function absences(int $tournamentId): array
    {
        $rows = $this->database->fetchAll('SELECT user_id, round FROM ' . $this->table('tournament_absences') . ' WHERE tournament_id = ? ORDER BY round', [$tournamentId]);
        $absences = [];
        foreach ($rows as $row) {
            $absences[self::intOf($row['user_id'])][] = self::intOf($row['round']);
        }

        return $absences;
    }

    /***************************************
     * TOURNAMENT TABLES: CREATE A DISPUTE *
     ***************************************/

    /**
     * Notes a player's request to look at a board and returns its id.
     */
    public function createDispute(int $tournamentId, int $pairingId, int $raisedBy, string $reason, int $now): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('tournament_disputes') . ' (tournament_id, pairing_id, raised_by, reason, decision_note, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$tournamentId, $pairingId, $raisedBy, $reason, '', self::dateTime($now)],
        );

        return $this->database->lastInsertId();
    }

    /***********************************
     * TOURNAMENT TABLES: THE DISPUTES *
     ***********************************/

    /**
     * Disputes, the open ones first; for one tournament, or all when $tournamentId is null.
     *
     * @return list<array{id: int, tournamentId: int, pairingId: int, raisedBy: int, reason: string, state: string, decision: string, decisionNote: string, decidedBy: ?int, createdAt: ?int}> (PHPStan strict code check)
     */
    public function disputes(?int $tournamentId, bool $onlyOpen = false, int $limit = 100): array
    {
        $where = [];
        $values = [];
        if ($tournamentId !== null) {
            $where[] = 'tournament_id = ?';
            $values[] = $tournamentId;
        }
        if ($onlyOpen) {
            $where[] = "state = 'open'";
        }
        $rows = $this->database->fetchAll(
            'SELECT id, tournament_id, pairing_id, raised_by, reason, state, decision, decision_note, decided_by, created_at FROM '
            . $this->table('tournament_disputes') . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . " ORDER BY state = 'open' DESC, id DESC LIMIT " . max(1, min(500, $limit)),
            $values,
        );

        return array_map(fn (array $row): array => [
            'id' => self::intOf($row['id']),
            'tournamentId' => self::intOf($row['tournament_id']),
            'pairingId' => self::intOf($row['pairing_id']),
            'raisedBy' => self::intOf($row['raised_by']),
            'reason' => self::textOf($row['reason']),
            'state' => self::textOf($row['state']),
            'decision' => self::textOf($row['decision']),
            'decisionNote' => self::textOf($row['decision_note']),
            'decidedBy' => self::intOrNull($row['decided_by']),
            'createdAt' => self::timestampOrNull($row['created_at']),
        ], $rows);
    }

    /***************************************
     * TOURNAMENT TABLES: DECIDE A DISPUTE *
     ***************************************/

    /**
     * Writes the organiser's answer to an open dispute; one already decided
     * stays as it is.
     */
    public function decideDispute(int $disputeId, string $decision, string $note, int $decidedBy, int $now): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('tournament_disputes') . " SET state = 'decided', decision = ?, decision_note = ?, decided_by = ?, decided_at = ? WHERE id = ? AND state = 'open'",
            [$decision, $note, $decidedBy, self::dateTime($now), $disputeId],
        );
    }

    /***************************************
     * TOURNAMENT TABLES: WRITE A LOG LINE *
     ***************************************/

    /**
     * Adds a line to the tournament log: who did what (details cut to 500
     * letters).
     */
    public function log(int $tournamentId, ?int $userId, string $action, string $details, int $now): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('tournament_log') . ' (tournament_id, user_id, action, details, created_at) VALUES (?, ?, ?, ?, ?)',
            [$tournamentId, $userId, $action, mb_substr($details, 0, 500), self::dateTime($now)],
        );
    }

    /*******************************************
     * TOURNAMENT TABLES: THE NEWEST LOG LINES *
     *******************************************/

    /**
     * The newest log lines of a tournament.
     *
     * @return list<array{userId: ?int, action: string, details: string, createdAt: ?int}> (PHPStan strict code check)
     */
    public function logOf(int $tournamentId, int $limit = 50): array
    {
        $rows = $this->database->fetchAll(
            'SELECT user_id, action, details, created_at FROM ' . $this->table('tournament_log') . ' WHERE tournament_id = ? ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)),
            [$tournamentId],
        );

        return array_map(fn (array $row): array => [
            'userId' => self::intOrNull($row['user_id']),
            'action' => self::textOf($row['action']),
            'details' => self::textOf($row['details']),
            'createdAt' => self::timestampOrNull($row['created_at']),
        ], $rows);
    }

    /***********************************
     * TOURNAMENT TABLES: MAY ORGANISE *
     ***********************************/

    /**
     * True when an admin allowed this member to create tournaments.
     */
    public function canOrganise(int $userId): bool
    {
        return self::intOf($this->database->fetchValue('SELECT can_organise FROM ' . $this->table('users') . ' WHERE id = ?', [$userId])) === 1;
    }

    /***************************************
     * TOURNAMENT TABLES: SET MAY ORGANISE *
     ***************************************/

    /**
     * Allows a member to create tournaments, or takes it back.
     */
    public function setCanOrganise(int $userId, bool $canOrganise): void
    {
        $this->database->run('UPDATE ' . $this->table('users') . ' SET can_organise = ? WHERE id = ?', [$canOrganise ? 1 : 0, $userId]);
    }

    /***********************************************
     * TOURNAMENT TABLES: MEMBERS WHO MAY ORGANISE *
     ***********************************************/

    /**
     * Every member allowed to create tournaments: id and name, by name.
     *
     * @return array<int, string> user id => name of everyone allowed to organise (PHPStan strict code check)
     */
    public function organiserNames(): array
    {
        $rows = $this->database->fetchAll('SELECT id, username FROM ' . $this->table('users') . ' WHERE can_organise = 1 ORDER BY username');
        $names = [];
        foreach ($rows as $row) {
            $names[self::intOf($row['id'])] = self::textOf($row['username']);
        }

        return $names;
    }

    /***************************************************
     * TOURNAMENT TABLES: LINK A GUEST TO A TOURNAMENT *
     ***************************************************/

    /**
     * Notes the tournament a guest login was made for.
     */
    public function setGuestTournament(int $userId, int $tournamentId): void
    {
        $this->database->run('UPDATE ' . $this->table('users') . ' SET guest_tournament_id = ? WHERE id = ?', [$tournamentId, $userId]);
    }

    /************************************************
     * TOURNAMENT TABLES: THE TOURNAMENT OF A GUEST *
     ************************************************/

    /** The tournament a guest login belongs to, or null for a normal member. */
    public function guestTournamentOf(int $userId): ?int
    {
        return self::intOrNull($this->database->fetchValue('SELECT guest_tournament_id FROM ' . $this->table('users') . ' WHERE id = ?', [$userId]));
    }

    /** A setting as the database stores it: booleans as 1/0, the planned start as a date and time. */
    private static function settingValue(string $column, string|int|bool|null $value): string|int|null
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if ($column === 'starts_at') {
            return is_int($value) && $value > 0 ? self::dateTime($value) : null;
        }

        return $value;
    }

    /******************************************
     * TOURNAMENT TABLES: FIND PLAYERS TO ADD *
     ******************************************/

    /**
     * Members who match a player query and are not in this tournament yet,
     * strongest first. Only active people: no computer players, no guest
     * logins of other tournaments. The place in the field is applied
     * afterwards by PlayerQuery::apply().
     *
     * @return list<array{id: int, username: string, rating: int, games: int, joinedAt: int}> (PHPStan strict code check)
     */
    public function findPlayers(PlayerQuery $query, int $tournamentId, string $speed, int $startRating, int $now): array
    {
        $users = $this->table('users');
        $sql = 'SELECT u.id, u.username, u.created_at, COALESCE(r.rating, ?) AS rating, COALESCE(r.games_played, 0) AS games'
            . ' FROM ' . $users . ' u'
            . ' LEFT JOIN ' . $this->table('ratings') . ' r ON r.user_id = u.id AND r.speed = ?'
            . " WHERE u.state = 'active' AND u.computer_player_id IS NULL"
            . ' AND (u.guest_tournament_id IS NULL OR u.guest_tournament_id = ?)'
            . ' AND u.id NOT IN (SELECT p.user_id FROM ' . $this->table('tournament_players') . ' p WHERE p.tournament_id = ?)';
        $parameters = [$startRating, $speed, $tournamentId, $tournamentId];

        // --- Each filter adds one condition with its value as a parameter ---
        if ($query->ratingFrom !== null) {
            $sql .= ' AND COALESCE(r.rating, ?) >= ?';
            array_push($parameters, $startRating, $query->ratingFrom);
        }
        if ($query->ratingTo !== null) {
            $sql .= ' AND COALESCE(r.rating, ?) <= ?';
            array_push($parameters, $startRating, $query->ratingTo);
        }
        if ($query->gamesFrom !== null) {
            $sql .= ' AND COALESCE(r.games_played, 0) >= ?';
            $parameters[] = $query->gamesFrom;
        }
        if ($query->gamesTo !== null) {
            $sql .= ' AND COALESCE(r.games_played, 0) <= ?';
            $parameters[] = $query->gamesTo;
        }
        if ($query->joinedAfter !== null) {
            $sql .= ' AND u.created_at >= ?';
            $parameters[] = $query->joinedAfter . ' 00:00:00';
        }
        if ($query->joinedBefore !== null) {
            $sql .= ' AND u.created_at <= ?';
            $parameters[] = $query->joinedBefore . ' 23:59:59';
        }
        if ($query->activeDays !== null) {
            $sql .= ' AND u.last_seen_at >= ?';
            $parameters[] = self::dateTime($now - $query->activeDays * 86400);
        }
        if ($query->classId !== null) {
            $sql .= ' AND u.id IN (SELECT m.user_id FROM ' . $this->table('school_class_members') . ' m WHERE m.class_id = ?)';
            $parameters[] = $query->classId;
        }
        if ($query->nameContains !== '') {
            // % and _ typed by the organiser are letters, not wildcards.
            $sql .= ' AND u.username LIKE ?';
            $parameters[] = '%' . addcslashes($query->nameContains, '%_\\') . '%';
        }
        $sql .= ' ORDER BY rating DESC, u.username LIMIT ' . self::MOST_FOUND;

        return array_map(fn (array $row): array => [
            'id' => self::intOf($row['id']),
            'username' => self::textOf($row['username']),
            'rating' => self::intOf($row['rating']),
            'games' => self::intOf($row['games']),
            'joinedAt' => self::timestampOrNull($row['created_at']) ?? 0,
        ], $this->database->fetchAll($sql, $parameters));
    }

    /****************************************
     * TOURNAMENT TABLES: CHECK A PLAYER IN *
     ****************************************/

    /**
     * Notes that a player checked in for a round; checking in twice changes
     * nothing.
     */
    public function checkIn(int $tournamentId, int $userId, int $round, int $now): void
    {
        $this->database->run(
            'INSERT IGNORE INTO ' . $this->table('tournament_check_ins') . ' (tournament_id, user_id, round, created_at) VALUES (?, ?, ?, ?)',
            [$tournamentId, $userId, $round, self::dateTime($now)],
        );
    }

    /*************************************
     * TOURNAMENT TABLES: WHO CHECKED IN *
     *************************************/

    /**
     * The players who checked in for one round.
     *
     * @return list<int> the players who checked in for one round (PHPStan strict code check)
     */
    public function checkedIn(int $tournamentId, int $round): array
    {
        $rows = $this->database->fetchAll(
            'SELECT user_id FROM ' . $this->table('tournament_check_ins') . ' WHERE tournament_id = ? AND round = ?',
            [$tournamentId, $round],
        );

        return array_map(fn (array $row): int => self::intOf($row['user_id']), $rows);
    }

    /*******************************************
     * TOURNAMENT TABLES: MARK A REMINDER SENT *
     *******************************************/

    /** Marks a notice as sent; false when it was sent before (each goes out once). */
    public function markReminderSent(int $tournamentId, string $kind, int $round, int $now): bool
    {
        $statement = $this->database->run(
            'INSERT IGNORE INTO ' . $this->table('tournament_reminders') . ' (tournament_id, kind, round, sent_at) VALUES (?, ?, ?, ?)',
            [$tournamentId, $kind, $round, self::dateTime($now)],
        );

        return $statement->rowCount() === 1;
    }

    /************************************************
     * TOURNAMENT TABLES: TURNING ROWS INTO OBJECTS *
     ************************************************/

    /**
     * @param array<string, mixed> $row (PHPStan strict code check)
     */
    private static function tournamentFrom(array $row): Tournament
    {
        $tieBreaks = array_values(array_filter(explode(',', self::textOf($row['tie_breaks'])), fn (string $key): bool => $key !== ''));

        return new Tournament(
            self::intOf($row['id']),
            self::textOf($row['name']),
            self::textOf($row['description']),
            self::textOf($row['format']),
            self::textOf($row['status']),
            self::intOf($row['is_paused']) === 1,
            self::textOf($row['registration']),
            $row['invite_token'] === null ? null : self::textOf($row['invite_token']),
            self::intOf($row['max_players']),
            self::textOf($row['pace']),
            self::intOf($row['days_per_move']),
            self::textOf($row['time_control']),
            self::intOf($row['round_days']),
            self::intOf($row['rounds_planned']),
            self::intOf($row['double_round']) === 1,
            self::intOf($row['knockout_games']),
            self::intOf($row['third_place']) === 1,
            self::intOf($row['is_rated']) === 1,
            self::intOf($row['allow_computers']) === 1,
            self::intOf($row['confirm_pairings']) === 1,
            self::textOf($row['forfeit_rule']),
            self::intOf($row['bye_halves']),
            self::intOf($row['absence_bye_halves']),
            $tieBreaks,
            max(1, self::intOf($row['divisions'])),
            self::intOf($row['promote_count']),
            self::intOf($row['relegate_count']),
            self::intOf($row['season']),
            self::intOrNull($row['previous_season_id']),
            self::intOf($row['current_round']),
            self::intOf($row['created_by']),
            self::timestampOrNull($row['created_at']) ?? 0,
            self::timestampOrNull($row['started_at']),
            self::timestampOrNull($row['finished_at']),
            self::timestampOrNull($row['starts_at']),
            self::intOf($row['round_gap_days']),
            TournamentCalendar::weekdaysFrom(self::textOf($row['rest_weekdays'])),
            TournamentCalendar::datesFrom(self::textOf($row['blocked_dates'])),
            self::intOf($row['early_rounds']) === 1,
            self::intOf($row['forfeits_rated']) === 1,
            self::intOf($row['armageddon_higher_black']) === 1,
            self::intOf($row['withdrawal_removes']) === 1,
            self::intOf($row['check_in_minutes']),
        );
    }

    /**
     * @param array<string, mixed> $row (PHPStan strict code check)
     */
    private static function pairingFrom(array $row): Pairing
    {
        return new Pairing(
            self::intOf($row['id']),
            self::intOf($row['tournament_id']),
            self::intOf($row['round']),
            self::intOf($row['division']),
            self::intOf($row['board']),
            self::intOf($row['match_number']),
            self::intOf($row['game_number']),
            self::intOf($row['is_armageddon']) === 1,
            self::intOf($row['white_id']),
            self::intOrNull($row['black_id']),
            self::intOrNull($row['game_id']),
            self::textOf($row['state']),
            self::textOf($row['outcome']),
            self::intOf($row['white_halves']),
            self::intOf($row['black_halves']),
            self::timestampOrNull($row['deadline_at']),
        );
    }
}
