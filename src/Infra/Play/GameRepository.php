<?php

/***********************************
 * THE GAMES AND GAME MOVES TABLES *
 ***********************************/

declare(strict_types=1);

namespace PhpChess\Infra\Play;

use PhpChess\Domain\Play\Game;
use PhpChess\Infra\Repository;

/**
 * Used by Games for every change to a game, and by the pages and jobs that
 * list or read games. All SQL for the games and game_moves tables is here.
 * findForUpdate() locks the game row and must be called inside a
 * transaction; writeResult() is the only code that writes a result, and
 * only Games calls it, with the row locked.
 */
final class GameRepository extends Repository
{
    /** The SQL condition "it is this player's turn" (two "?" for the user id). */
    private const string WAITING_FOR_PLAYER = " AND ((white_id = ? AND current_fen LIKE '% w %') OR (black_id = ? AND current_fen LIKE '% b %'))";

    /*********************************************
     * GAME TABLES: CREATE A CORRESPONDENCE GAME *
     *********************************************/

    /** Creates a running game with days per move and returns its id. */
    public function create(int $whiteId, int $blackId, string $speed, ?int $daysPerMove, bool $isRated, string $startFen, int $now, ?int $moveDeadlineAt): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('games')
            . ' (white_id, black_id, speed, days_per_move, is_rated, start_fen, current_fen, ply, state, started_at, move_deadline_at)'
            . " VALUES (?, ?, ?, ?, ?, ?, ?, 0, 'running', ?, ?)",
            [
                $whiteId, $blackId, $speed, $daysPerMove, $isRated ? 1 : 0, $startFen, $startFen,
                self::dateTime($now), $moveDeadlineAt === null ? null : self::dateTime($moveDeadlineAt),
            ],
        );

        return $this->database->lastInsertId();
    }

    /************************************
     * GAME TABLES: CREATE A TIMED GAME *
     ************************************/

    /**
     * Creates a running timed game and returns its id. Both clocks start
     * full; White's clock runs from now (there is no abort timer).
     */
    public function createTimed(int $whiteId, int $blackId, string $speed, string $timeControl, int $baseMs, int $incrementMs, bool $isRated, string $startFen, int $nowMs, int $flagDeadlineMs): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('games')
            . ' (white_id, black_id, speed, is_rated, start_fen, current_fen, ply, state, started_at, move_deadline_at,'
            . ' time_control, increment_ms, white_ms_left, black_ms_left, turn_saved_ms)'
            . " VALUES (?, ?, ?, ?, ?, ?, 0, 'running', ?, ?, ?, ?, ?, ?, ?)",
            [
                $whiteId, $blackId, $speed, $isRated ? 1 : 0, $startFen, $startFen,
                self::dateTimeMs($nowMs), self::dateTimeMs($flagDeadlineMs),
                $timeControl, $incrementMs, $baseMs, $baseMs, $nowMs,
            ],
        );

        return $this->database->lastInsertId();
    }

    /****************************
     * GAME TABLES: FIND A GAME *
     ****************************/

    /** The game with this id, or null. */
    public function find(int $gameId): ?Game
    {
        return $this->toGame($this->database->fetchRow('SELECT * FROM ' . $this->table('games') . ' WHERE id = ?', [$gameId]));
    }

    /***********************************
     * GAME TABLES: FIND SEVERAL GAMES *
     ***********************************/

    /**
     * Several games read at once, by their id; ids without a game are left out.
     *
     * @param list<int> $gameIds (PHPStan strict code check)
     * @return array<int, Game> (PHPStan strict code check)
     */
    public function findMany(array $gameIds): array
    {
        if ($gameIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($gameIds), '?'));
        $rows = $this->database->fetchAll('SELECT * FROM ' . $this->table('games') . ' WHERE id IN (' . $placeholders . ')', $gameIds);
        $games = [];
        foreach ($this->toGames($rows) as $game) {
            $games[$game->id] = $game;
        }

        return $games;
    }

    /*************************************
     * GAME TABLES: FIND AND LOCK A GAME *
     *************************************/

    /** Reads the game and locks its row until the transaction ends; null when there is none. */
    public function findForUpdate(int $gameId): ?Game
    {
        return $this->toGame($this->database->fetchRow('SELECT * FROM ' . $this->table('games') . ' WHERE id = ? FOR UPDATE', [$gameId]));
    }

    /*********************************
     * GAME TABLES: A PLAYER'S GAMES *
     *********************************/

    /**
     * A player's games, newest first: running ones, or finished ones (the archive).
     *
     * @return list<Game> (PHPStan strict code check)
     */
    public function listForPlayer(int $userId, string $state, int $limit = 100): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM ' . $this->table('games') . ' WHERE (white_id = ? OR black_id = ?) AND state = ?'
            . ' ORDER BY COALESCE(ended_at, last_move_at, started_at) DESC, id DESC LIMIT ' . max(1, $limit),
            [$userId, $userId, $state],
        );

        return $this->toGames($rows);
    }

    /*******************************************
     * GAME TABLES: GAMES WAITING FOR A PLAYER *
     *******************************************/

    /**
     * The running games where it is this player's turn, the oldest wait
     * first (the start page, a page of $limit games from $offset). Whose
     * turn it is stands in the FEN: " w " or " b " after the board part.
     *
     * @return list<Game> (PHPStan strict code check)
     */
    public function listWaitingFor(int $userId, int $limit, int $offset): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM ' . $this->table('games') . ' WHERE state = ?' . self::WAITING_FOR_PLAYER
            . ' ORDER BY COALESCE(last_move_at, started_at) ASC, id ASC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            [Game::STATE_RUNNING, $userId, $userId],
        );

        return $this->toGames($rows);
    }

    /***********************************************
     * GAME TABLES: GAMES WAITING FOR THE OPPONENT *
     ***********************************************/

    /**
     * The running games where it is the opponent's turn, the latest move
     * first (the start page's "My games").
     *
     * @return list<Game> (PHPStan strict code check)
     */
    public function listOpponentToMove(int $userId, int $limit): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM ' . $this->table('games') . ' WHERE state = ?'
            . " AND ((white_id = ? AND current_fen LIKE '% b %') OR (black_id = ? AND current_fen LIKE '% w %'))"
            . ' ORDER BY COALESCE(last_move_at, started_at) DESC, id DESC LIMIT ' . max(1, $limit),
            [Game::STATE_RUNNING, $userId, $userId],
        );

        return $this->toGames($rows);
    }

    /*************************************************
     * GAME TABLES: COUNT GAMES WAITING FOR A PLAYER *
     *************************************************/

    /** How many running games wait for this player's move (for paging the start page list). */
    public function countWaitingFor(int $userId): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('games') . ' WHERE state = ?' . self::WAITING_FOR_PLAYER,
            [Game::STATE_RUNNING, $userId, $userId],
        ));
    }

    /*********************************
     * GAME TABLES: EVERYONE'S GAMES *
     *********************************/

    /**
     * Games of everyone in one state, newest first, for watching and the admin's list.
     *
     * @return list<Game> (PHPStan strict code check)
     */
    public function listAll(string $state, int $limit = 100): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM ' . $this->table('games') . ' WHERE state = ?'
            . ' ORDER BY COALESCE(ended_at, last_move_at, started_at) DESC, id DESC LIMIT ' . max(1, $limit),
            [$state],
        );

        return $this->toGames($rows);
    }

    /******************************
     * GAME TABLES: OVERDUE GAMES *
     ******************************/

    /**
     * The ids of running games whose move deadline has passed, for the clock job.
     *
     * @return list<int> (PHPStan strict code check)
     */
    public function overdueGameIds(int $now, int $limit = 50): array
    {
        $rows = $this->database->fetchAll(
            'SELECT id FROM ' . $this->table('games') . " WHERE state = 'running' AND move_deadline_at < ?"
            . ' ORDER BY move_deadline_at LIMIT ' . max(1, $limit),
            [self::dateTime($now)],
        );

        return array_map(fn (array $row): int => self::intOf($row['id']), $rows);
    }

    /**********************************************
     * GAME TABLES: NEW TIMED GAME NOT YET OPENED *
     **********************************************/

    /**
     * The newest running timed game this player has not opened yet, or
     * null: someone accepted their open challenge, so the Play page goes there.
     */
    public function newTimedGameNotSeenBy(int $userId): ?int
    {
        return self::intOrNull($this->database->fetchValue(
            'SELECT id FROM ' . $this->table('games') . " WHERE state = 'running' AND time_control IS NOT NULL"
            . ' AND ((white_id = ? AND white_seen_at IS NULL) OR (black_id = ? AND black_seen_at IS NULL)) ORDER BY id DESC LIMIT 1',
            [$userId, $userId],
        ));
    }

    /**********************************************
     * GAME TABLES: COUNT TIMED GAMES ON THE SITE *
     **********************************************/

    /** How many timed games are running on the whole site. */
    public function countRunningTimed(): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('games') . " WHERE state = 'running' AND time_control IS NOT NULL",
        ));
    }

    /*********************************************
     * GAME TABLES: COUNT A PLAYER'S TIMED GAMES *
     *********************************************/

    /** How many timed games a player has running. */
    public function countRunningTimedOf(int $userId): int
    {
        return self::intOf($this->database->fetchValue(
            'SELECT COUNT(*) FROM ' . $this->table('games') . " WHERE state = 'running' AND time_control IS NOT NULL AND (white_id = ? OR black_id = ?)",
            [$userId, $userId],
        ));
    }

    /************************************************
     * GAME TABLES: A PLAYER'S CORRESPONDENCE GAMES *
     ************************************************/

    /**
     * A player's running correspondence games, for vacations.
     *
     * @return list<Game> (PHPStan strict code check)
     */
    public function runningCorrespondenceGamesOf(int $userId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT * FROM ' . $this->table('games') . " WHERE state = 'running' AND speed = 'correspondence' AND (white_id = ? OR black_id = ?)",
            [$userId, $userId],
        );

        return $this->toGames($rows);
    }

    /********************************
     * GAME TABLES: MOVES OF A GAME *
     ********************************/

    /**
     * Every move of the game in order, from ply 1, or only the ones after $sincePly.
     *
     * @return list<array{ply: int, uci: string, san: string, fen_after: string}> (PHPStan strict code check)
     */
    public function moves(int $gameId, int $sincePly = 0): array
    {
        $rows = $this->database->fetchAll(
            'SELECT ply, uci, san, fen_after FROM ' . $this->table('game_moves') . ' WHERE game_id = ? AND ply > ? ORDER BY ply',
            [$gameId, $sincePly],
        );
        $moves = [];
        foreach ($rows as $row) {
            $moves[] = [
                'ply' => self::intOf($row['ply']),
                'uci' => self::textOf($row['uci']),
                'san' => self::textOf($row['san']),
                'fen_after' => self::textOf($row['fen_after']),
            ];
        }

        return $moves;
    }

    /*******************************************
     * GAME TABLES: THE MOVES OF SEVERAL GAMES *
     *******************************************/

    /**
     * The moves of several games as notation ("Nf3"), by game id, in the order played.
     *
     * @param list<int> $gameIds (PHPStan strict code check)
     * @return array<int, list<string>> (PHPStan strict code check)
     */
    public function sanMovesOf(array $gameIds): array
    {
        if ($gameIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($gameIds), '?'));
        $rows = $this->database->fetchAll(
            'SELECT game_id, san FROM ' . $this->table('game_moves') . ' WHERE game_id IN (' . $placeholders . ') ORDER BY game_id, ply',
            $gameIds,
        );
        $moves = [];
        foreach ($rows as $row) {
            $moves[self::intOf($row['game_id'])][] = self::textOf($row['san']);
        }

        return $moves;
    }

    /*****************************
     * GAME TABLES: STORE A MOVE *
     *****************************/

    /**
     * Stores one move and the game's new position, inside the move
     * transaction. The primary key (game_id, ply) refuses a second move
     * with the same number.
     */
    public function addMove(int $gameId, int $ply, string $uci, string $san, string $fenAfter, int $now, ?int $moveDeadlineAt): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('game_moves') . ' (game_id, ply, uci, san, fen_after, played_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$gameId, $ply, $uci, $san, $fenAfter, self::dateTime($now)],
        );
        // A move answers any draw offer: it is declined by playing on.
        $this->database->run(
            'UPDATE ' . $this->table('games') . ' SET current_fen = ?, ply = ?, last_move_at = ?, move_deadline_at = ?, draw_offered_by = NULL WHERE id = ?',
            [$fenAfter, $ply, self::dateTime($now), $moveDeadlineAt === null ? null : self::dateTime($moveDeadlineAt), $gameId],
        );
    }

    /*************************************
     * GAME TABLES: REMOVE THE LAST MOVE *
     *************************************/

    /**
     * Takes the game's last move back (a tutor game's "Try that move
     * again", inside the take-back transaction): the move row goes and the
     * game returns to the position before it.
     */
    public function removeLastMove(int $gameId, int $ply, string $fenBefore): void
    {
        $this->database->run('DELETE FROM ' . $this->table('game_moves') . ' WHERE game_id = ? AND ply = ?', [$gameId, $ply]);
        $this->database->run(
            'UPDATE ' . $this->table('games') . ' SET current_fen = ?, ply = ?, draw_offered_by = NULL WHERE id = ?',
            [$fenBefore, $ply - 1, $gameId],
        );
    }

    /*********************************
     * GAME TABLES: WRITE THE RESULT *
     *********************************/

    /** Writes the result of a running game and clears its offers. Only Games calls this, with the row locked. */
    public function writeResult(int $gameId, string $result, string $reason, int $now): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . " SET state = 'finished', result = ?, end_reason = ?, ended_at = ?,"
            . ' move_deadline_at = NULL, draw_offered_by = NULL, premove_by = NULL, premove_uci = NULL, premove_ply = NULL,'
            . " pace_offered_by = NULL, pace_offer = NULL WHERE id = ? AND state = 'running'",
            [$result, $reason, self::dateTime($now), $gameId],
        );
    }

    /*****************************************
     * GAME TABLES: WRITE A CORRECTED RESULT *
     *****************************************/

    /**
     * Writes a corrected result into a finished game. Only Games calls
     * this, with the row locked.
     */
    public function writeCorrectedResult(int $gameId, string $result, string $reason, int $now): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . " SET result = ?, end_reason = ?, ended_at = ? WHERE id = ? AND state = 'finished'",
            [$result, $reason, self::dateTime($now), $gameId],
        );
    }

    /***********************************
     * GAME TABLES: STORE A DRAW OFFER *
     ***********************************/

    /** Stores who offered a draw, or clears the offer with null. */
    public function setDrawOffer(int $gameId, ?int $userId): void
    {
        $this->database->run('UPDATE ' . $this->table('games') . ' SET draw_offered_by = ? WHERE id = ?', [$userId, $gameId]);
    }

    /**************************************
     * GAME TABLES: STORE A REMATCH OFFER *
     **************************************/

    /** Stores who offered a rematch, or clears the offer with null. */
    public function setRematchOffer(int $gameId, ?int $userId): void
    {
        $this->database->run('UPDATE ' . $this->table('games') . ' SET rematch_offered_by = ? WHERE id = ?', [$userId, $gameId]);
    }

    /**************************************
     * GAME TABLES: LINK THE REMATCH GAME *
     **************************************/

    /** Links the game to its rematch and clears the offer. */
    public function setRematchGame(int $gameId, int $rematchGameId): void
    {
        $this->database->run('UPDATE ' . $this->table('games') . ' SET rematch_game_id = ?, rematch_offered_by = NULL WHERE id = ?', [$rematchGameId, $gameId]);
    }

    /*********************************
     * GAME TABLES: STORE A DEADLINE *
     *********************************/

    /** Stores the move deadline, or clears it with null. */
    public function setDeadline(int $gameId, ?int $moveDeadlineAt): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . ' SET move_deadline_at = ? WHERE id = ?',
            [$moveDeadlineAt === null ? null : self::dateTime($moveDeadlineAt), $gameId],
        );
    }

    /**********************************
     * GAME TABLES: STORE BOTH CLOCKS *
     **********************************/

    /**
     * Writes both clocks after a move in a timed game, inside the move
     * transaction: the new turn begins now and is not yet delivered.
     * The deadline is the latest moment the new mover's flag can fall.
     */
    public function setClocks(int $gameId, int $whiteMsLeft, int $blackMsLeft, int $turnSavedMs, int $flagDeadlineMs): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . ' SET white_ms_left = ?, black_ms_left = ?, turn_saved_ms = ?, turn_delivered_ms = NULL,'
            . ' move_deadline_at = ? WHERE id = ?',
            [$whiteMsLeft, $blackMsLeft, $turnSavedMs, self::dateTimeMs($flagDeadlineMs), $gameId],
        );
    }

    /***********************************************
     * GAME TABLES: NOTE WHEN A MOVE WAS DELIVERED *
     ***********************************************/

    /**
     * Notes the moment the player to move first received the last move, so
     * the wait does not count as thinking time. Only the first delivery of this very turn
     * counts: the ply and "not yet delivered" are part of the condition, so
     * a poll that read the game before a newer move can not mark that one.
     */
    public function markDelivered(int $gameId, int $ply, int $nowMs): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . " SET turn_delivered_ms = ? WHERE id = ? AND ply = ? AND state = 'running'"
            . ' AND time_control IS NOT NULL AND turn_delivered_ms IS NULL',
            [$nowMs, $gameId, $ply],
        );
    }

    /********************************
     * GAME TABLES: STORE A PREMOVE *
     ********************************/

    /** Stores a premove, or clears it with nulls. */
    public function setPremove(int $gameId, ?int $userId, ?string $uci, ?int $ply): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . ' SET premove_by = ?, premove_uci = ?, premove_ply = ? WHERE id = ?',
            [$userId, $uci, $ply, $gameId],
        );
    }

    /***********************************
     * GAME TABLES: STORE A PACE OFFER *
     ***********************************/

    /** Stores a pace proposal ("10+5" or "3d"), or clears it with nulls. */
    public function setPaceOffer(int $gameId, ?int $userId, ?string $offer): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . ' SET pace_offered_by = ?, pace_offer = ? WHERE id = ?',
            [$userId, $offer, $gameId],
        );
    }

    /********************************
     * GAME TABLES: SWITCH TO TIMED *
     ********************************/

    /** Makes the game timed: both clocks restart at the base time, the mover's clock runs from now. */
    public function switchToTimed(int $gameId, string $timeControl, int $baseMs, int $incrementMs, int $nowMs, int $flagDeadlineMs): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . ' SET time_control = ?, increment_ms = ?, white_ms_left = ?, black_ms_left = ?,'
            . ' turn_saved_ms = ?, turn_delivered_ms = NULL, days_per_move = NULL, move_deadline_at = ?,'
            . ' pace_offered_by = NULL, pace_offer = NULL, premove_by = NULL, premove_uci = NULL, premove_ply = NULL WHERE id = ?',
            [$timeControl, $incrementMs, $baseMs, $baseMs, $nowMs, self::dateTimeMs($flagDeadlineMs), $gameId],
        );
    }

    /*****************************************
     * GAME TABLES: SWITCH TO CORRESPONDENCE *
     *****************************************/

    /** Makes the game correspondence: days per move, no clocks, no premove. */
    public function switchToCorrespondence(int $gameId, int $daysPerMove, int $moveDeadlineAt): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('games') . ' SET time_control = NULL, increment_ms = NULL, white_ms_left = NULL, black_ms_left = NULL,'
            . ' turn_saved_ms = NULL, turn_delivered_ms = NULL, days_per_move = ?, move_deadline_at = ?,'
            . ' pace_offered_by = NULL, pace_offer = NULL, premove_by = NULL, premove_uci = NULL, premove_ply = NULL WHERE id = ?',
            [$daysPerMove, self::dateTime($moveDeadlineAt), $gameId],
        );
    }

    /**********************************************
     * GAME TABLES: NOTE THAT A PLAYER IS LOOKING *
     **********************************************/

    /** Notes that a player ('w' or 'b') has the game open now, for live delivery. */
    public function markSeen(int $gameId, string $colour, int $now): void
    {
        $column = $colour === 'w' ? 'white_seen_at' : 'black_seen_at';
        $this->database->run('UPDATE ' . $this->table('games') . ' SET ' . $column . ' = ? WHERE id = ?', [self::dateTime($now), $gameId]);
    }

    /************************
     * GAME TABLES: HELPERS *
     ************************/

    /** Unix milliseconds as a database time with milliseconds. */
    private static function dateTimeMs(int $milliseconds): string
    {
        return gmdate('Y-m-d H:i:s', intdiv($milliseconds, 1000)) . sprintf('.%03d', $milliseconds % 1000);
    }

    /**
     * Turns rows into Games, leaving out any that cannot be read.
     *
     * @param list<array<string, mixed>> $rows (PHPStan strict code check)
     * @return list<Game> (PHPStan strict code check)
     */
    private function toGames(array $rows): array
    {
        $games = [];
        foreach ($rows as $row) {
            $game = $this->toGame($row);
            if ($game !== null) {
                $games[] = $game;
            }
        }

        return $games;
    }

    /**
     * Turns one row into a Game; null for no row.
     *
     * @param array<string, mixed>|null $row (PHPStan strict code check)
     */
    private function toGame(?array $row): ?Game
    {
        if ($row === null) {
            return null;
        }

        return new Game(
            id: self::intOf($row['id']),
            whiteId: self::intOf($row['white_id']),
            blackId: self::intOf($row['black_id']),
            speed: self::textOf($row['speed']),
            daysPerMove: self::intOrNull($row['days_per_move']),
            isRated: self::intOf($row['is_rated']) === 1,
            startFen: self::textOf($row['start_fen']),
            currentFen: self::textOf($row['current_fen']),
            ply: self::intOf($row['ply']),
            state: self::textOf($row['state']),
            result: isset($row['result']) ? self::textOf($row['result']) : null,
            endReason: isset($row['end_reason']) ? self::textOf($row['end_reason']) : null,
            drawOfferedBy: self::intOrNull($row['draw_offered_by']),
            rematchOfferedBy: self::intOrNull($row['rematch_offered_by']),
            rematchGameId: self::intOrNull($row['rematch_game_id']),
            startedAt: self::timestampOrNull($row['started_at']) ?? 0,
            lastMoveAt: self::timestampOrNull($row['last_move_at']),
            moveDeadlineAt: self::timestampOrNull($row['move_deadline_at']),
            endedAt: self::timestampOrNull($row['ended_at']),
            whiteSeenAt: self::timestampOrNull($row['white_seen_at']),
            blackSeenAt: self::timestampOrNull($row['black_seen_at']),
            timeControl: isset($row['time_control']) ? self::textOf($row['time_control']) : null,
            incrementMs: self::intOrNull($row['increment_ms'] ?? null),
            whiteMsLeft: self::intOrNull($row['white_ms_left'] ?? null),
            blackMsLeft: self::intOrNull($row['black_ms_left'] ?? null),
            turnSavedMs: self::intOrNull($row['turn_saved_ms'] ?? null),
            turnDeliveredMs: self::intOrNull($row['turn_delivered_ms'] ?? null),
            premoveBy: self::intOrNull($row['premove_by'] ?? null),
            premoveUci: isset($row['premove_uci']) ? self::textOf($row['premove_uci']) : null,
            premovePly: self::intOrNull($row['premove_ply'] ?? null),
            paceOfferedBy: self::intOrNull($row['pace_offered_by'] ?? null),
            paceOffer: isset($row['pace_offer']) ? self::textOf($row['pace_offer']) : null,
        );
    }
}
