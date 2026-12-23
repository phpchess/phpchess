<?php

/************************
 * THE CHALLENGES TABLE *
 ************************/

declare(strict_types=1);

namespace PhpChess\Infra\Play;

use PhpChess\Domain\Play\Challenge;
use PhpChess\Infra\Repository;

/**
 * Used by Challenges, the challenge pages and the clock job. All SQL for
 * the challenges table is here. take() is how a challenge is accepted: one
 * UPDATE that only succeeds while the challenge is still waiting, so an
 * open challenge can be accepted once, even when two players click at the
 * same moment (the database decides who was first).
 */
final class ChallengeRepository extends Repository
{
    /****************************************
     * CHALLENGES TABLE: CREATE A CHALLENGE *
     ****************************************/

    /** Creates a waiting challenge and returns its id; $timeControl "5+3" makes it timed, null correspondence. */
    public function create(string $kind, int $challengerId, ?int $opponentId, ?string $inviteTokenHash, string $colour, int $daysPerMove, bool $isRated, ?string $startFen, int $now, int $expiresAt, ?string $timeControl = null): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('challenges')
            . ' (kind, challenger_id, opponent_id, invite_token_hash, colour, days_per_move, is_rated, start_fen, state, created_at, expires_at, time_control, seen_at)'
            . " VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'waiting', ?, ?, ?, ?)",
            [
                $kind, $challengerId, $opponentId, $inviteTokenHash, $colour, $daysPerMove, $isRated ? 1 : 0, $startFen,
                self::dateTime($now), self::dateTime($expiresAt), $timeControl, self::dateTime($now),
            ],
        );

        return $this->database->lastInsertId();
    }

    /**************************************
     * CHALLENGES TABLE: FIND A CHALLENGE *
     **************************************/

    /** The challenge with this id, or null. */
    public function find(int $challengeId): ?Challenge
    {
        return $this->toChallenge($this->database->fetchRow('SELECT * FROM ' . $this->table('challenges') . ' WHERE id = ?', [$challengeId]));
    }

    /*************************************************
     * CHALLENGES TABLE: FIND AN INVITE BY ITS TOKEN *
     *************************************************/

    /** The challenge whose invite token has this hash, or null. */
    public function findByInviteTokenHash(string $tokenHash): ?Challenge
    {
        return $this->toChallenge($this->database->fetchRow('SELECT * FROM ' . $this->table('challenges') . ' WHERE invite_token_hash = ?', [$tokenHash]));
    }

    /*******************************
     * CHALLENGES TABLE: THE LOBBY *
     *******************************/

    /**
     * Waiting open challenges, oldest first: the lobby. A timed one shows
     * only while its poster's Play page is open: seen in the last
     * $onlineSeconds.
     *
     * @return list<Challenge> (PHPStan strict code check)
     */
    public function waitingOpen(int $now, int $limit = 100, int $onlineSeconds = 30): array
    {
        return $this->toChallenges($this->database->fetchAll(
            'SELECT * FROM ' . $this->table('challenges') . " WHERE kind = 'open' AND state = 'waiting' AND expires_at > ?"
            . ' AND (time_control IS NULL OR seen_at >= ?) ORDER BY id LIMIT ' . max(1, $limit),
            [self::dateTime($now), self::dateTime($now - $onlineSeconds)],
        ));
    }

    /*********************************************************
     * CHALLENGES TABLE: NOTE THAT THE POSTER IS STILL THERE *
     *********************************************************/

    /** Notes that the poster of open timed challenges is still on the Play page. */
    public function markPosterSeen(int $challengerId, int $now): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('challenges') . " SET seen_at = ? WHERE challenger_id = ? AND kind = 'open' AND state = 'waiting' AND time_control IS NOT NULL",
            [self::dateTime($now), $challengerId],
        );
    }

    /*************************************************
     * CHALLENGES TABLE: A USER'S WAITING CHALLENGES *
     *************************************************/

    /**
     * Waiting challenges a user sent, or received directly, newest first.
     *
     * @return list<Challenge> (PHPStan strict code check)
     */
    public function waitingFor(int $userId, int $now): array
    {
        return $this->toChallenges($this->database->fetchAll(
            'SELECT * FROM ' . $this->table('challenges') . " WHERE state = 'waiting' AND expires_at > ? AND (challenger_id = ? OR opponent_id = ?) ORDER BY id DESC",
            [self::dateTime($now), $userId, $userId],
        ));
    }

    /**************************************
     * CHALLENGES TABLE: TAKE A CHALLENGE *
     **************************************/

    /**
     * Takes a waiting challenge: marks it accepted by this user. Returns
     * false when someone was first, it expired, or it is no longer waiting.
     */
    public function take(int $challengeId, int $acceptingUserId, int $now): bool
    {
        $statement = $this->database->run(
            'UPDATE ' . $this->table('challenges') . ' SET state = ?, opponent_id = ?'
            . ' WHERE id = ? AND state = ? AND expires_at > ?',
            [Challenge::STATE_ACCEPTED, $acceptingUserId, $challengeId, Challenge::STATE_WAITING, self::dateTime($now)],
        );

        return $statement->rowCount() === 1;
    }

    /***********************************
     * CHALLENGES TABLE: LINK THE GAME *
     ***********************************/

    /** Links the challenge to the game it started. */
    public function setGame(int $challengeId, int $gameId): void
    {
        $this->database->run('UPDATE ' . $this->table('challenges') . ' SET game_id = ? WHERE id = ?', [$gameId, $challengeId]);
    }

    /***************************************
     * CHALLENGES TABLE: CLOSE A CHALLENGE *
     ***************************************/

    /** Moves a waiting challenge to another state (declined, cancelled). Returns false when it was not waiting. */
    public function close(int $challengeId, string $state): bool
    {
        $statement = $this->database->run(
            'UPDATE ' . $this->table('challenges') . " SET state = ? WHERE id = ? AND state = 'waiting'",
            [$state, $challengeId],
        );

        return $statement->rowCount() === 1;
    }

    /*******************************************
     * CHALLENGES TABLE: EXPIRE OLD CHALLENGES *
     *******************************************/

    /** Marks every waiting challenge past its expiry as expired (the clock job). Returns how many. */
    public function expireOld(int $now): int
    {
        return $this->database->run(
            'UPDATE ' . $this->table('challenges') . ' SET state = ? WHERE state = ? AND expires_at <= ?',
            [Challenge::STATE_EXPIRED, Challenge::STATE_WAITING, self::dateTime($now)],
        )->rowCount();
    }

    /**************************************************
     * CHALLENGES TABLE: TURNING ROWS INTO CHALLENGES *
     **************************************************/

    /**
     * Turns rows into Challenges, leaving out any that cannot be read.
     *
     * @param list<array<string, mixed>> $rows (PHPStan strict code check)
     * @return list<Challenge> (PHPStan strict code check)
     */
    private function toChallenges(array $rows): array
    {
        $challenges = [];
        foreach ($rows as $row) {
            $challenge = $this->toChallenge($row);
            if ($challenge !== null) {
                $challenges[] = $challenge;
            }
        }

        return $challenges;
    }

    /**
     * Turns one row into a Challenge; null for no row.
     *
     * @param array<string, mixed>|null $row (PHPStan strict code check)
     */
    private function toChallenge(?array $row): ?Challenge
    {
        if ($row === null) {
            return null;
        }

        return new Challenge(
            id: self::intOf($row['id']),
            kind: self::textOf($row['kind']),
            challengerId: self::intOf($row['challenger_id']),
            opponentId: self::intOrNull($row['opponent_id']),
            colour: self::textOf($row['colour']),
            daysPerMove: self::intOf($row['days_per_move']),
            isRated: self::intOf($row['is_rated']) === 1,
            startFen: isset($row['start_fen']) ? self::textOf($row['start_fen']) : null,
            state: self::textOf($row['state']),
            gameId: self::intOrNull($row['game_id']),
            createdAt: self::timestampOrNull($row['created_at']) ?? 0,
            expiresAt: self::timestampOrNull($row['expires_at']) ?? 0,
            timeControl: isset($row['time_control']) ? self::textOf($row['time_control']) : null,
        );
    }
}
