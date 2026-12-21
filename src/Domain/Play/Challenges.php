<?php

/*********************
 * MANAGE CHALLENGES *
 *********************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

use PhpChess\Domain\Notify\Notices;
use PhpChess\Infra\Database;
use PhpChess\Infra\Play\ChallengeRepository;
use PhpChess\Infra\System\SettingsRepository;

/**
 * Called by the ChallengeController, the API and the admin's games page.
 * Accepting a challenge starts the game in the same transaction as taking
 * the challenge, so a challenge never makes two games. Every new challenge
 * is checked against the admin's limits: days per move, how long each kind
 * waits, whether a start position may be given, and for a timed challenge
 * ("5+3") the allowed time controls and live-game limits.
 */
final class Challenges
{
    public function __construct(
        private readonly Database $database,              // the database connection, for the transaction
        private readonly ChallengeRepository $challenges, // the challenges table
        private readonly Games $games,                    // starts games (games table)
        private readonly PlayLimits $limits,              // the admin's limits on time controls and live games (games and settings tables)
        private readonly Notices $notices,                // tells players about challenges (notices table)
        private readonly SettingsRepository $settings,    // the admin's challenge settings: wait days, start positions (settings table)
    ) {
    }

    /****************************************
     * CHALLENGES: CREATE AN OPEN CHALLENGE *
     ****************************************/

    /**
     * Creates an open challenge anyone may accept and returns its id.
     * Refuses days per move or a time control the admin does not allow.
     */
    public function createOpen(int $challengerId, string $colour, int $daysPerMove, bool $isRated, int $now, string $timeControl = ''): int
    {
        $timeControl = $this->checkedTimeControl($timeControl, $challengerId);

        return $this->challenges->create(
            Challenge::KIND_OPEN,
            $challengerId,
            null,
            null,
            self::checkedColour($colour),
            $this->checkedDays($daysPerMove),
            $isRated,
            null,
            $now,
            $now + $this->expiryDays('challenge.open_days', 7) * Clocks::SECONDS_PER_DAY,
            $timeControl,
        );
    }

    /**********************************************
     * CHALLENGES: SEND A CHALLENGE TO ONE PLAYER *
     **********************************************/

    /**
     * Sends a challenge to one player, who is told about it, and returns its
     * id. Refuses a challenge to yourself, to someone outside your class,
     * and settings the admin does not allow.
     */
    public function createDirect(int $challengerId, int $opponentId, string $colour, int $daysPerMove, bool $isRated, string $startFen, int $now, string $timeControl = ''): int
    {
        if ($opponentId === $challengerId) {
            throw new PlayRefused('play.not_against_yourself');
        }
        $this->games->checkClassRule($challengerId, $opponentId);
        $timeControl = $this->checkedTimeControl($timeControl, $challengerId);
        $challengeId = $this->challenges->create(
            Challenge::KIND_DIRECT,
            $challengerId,
            $opponentId,
            null,
            self::checkedColour($colour),
            $this->checkedDays($daysPerMove),
            $isRated,
            $this->checkedFen($startFen),
            $now,
            $now + $this->expiryDays('challenge.direct_days', 14) * Clocks::SECONDS_PER_DAY,
            $timeControl,
        );
        $this->notices->tellAboutChallenge($opponentId, Notices::CHALLENGE_RECEIVED, $challengeId, null, $challengerId, $now);

        return $challengeId;
    }

    /*************************************
     * CHALLENGES: CREATE AN INVITE LINK *
     *************************************/

    /**
     * Creates an invite link and returns the challenge id and the secret
     * token for the link; only its hash is stored. Refuses settings the
     * admin does not allow.
     *
     * @return array{challenge_id: int, token: string} (PHPStan strict code check)
     */
    public function createInvite(int $challengerId, string $colour, int $daysPerMove, bool $isRated, string $startFen, int $now, string $timeControl = ''): array
    {
        $timeControl = $this->checkedTimeControl($timeControl, $challengerId);
        $token = bin2hex(random_bytes(16));
        $challengeId = $this->challenges->create(
            Challenge::KIND_INVITE,
            $challengerId,
            null,
            hash('sha256', $token),
            self::checkedColour($colour),
            $this->checkedDays($daysPerMove),
            $isRated,
            $this->checkedFen($startFen),
            $now,
            $now + $this->expiryDays('challenge.invite_days', 7) * Clocks::SECONDS_PER_DAY,
            $timeControl,
        );

        return ['challenge_id' => $challengeId, 'token' => $token];
    }

    /**********************************
     * CHALLENGES: ACCEPT A CHALLENGE *
     **********************************/

    /**
     * Accepts a challenge, starts the game and returns the game id.
     * Refuses when it is your own, not meant for you, already taken or expired.
     */
    public function accept(int $challengeId, int $userId, int $now, ?int $nowMs = null): int
    {
        return $this->database->transaction(function () use ($challengeId, $userId, $now, $nowMs): int {
            $challenge = $this->challenges->find($challengeId);
            if ($challenge === null || !$challenge->isWaiting($now)) {
                throw new PlayRefused('challenge.no_longer_open');
            }
            if ($challenge->challengerId === $userId) {
                throw new PlayRefused('challenge.own');
            }
            if ($challenge->kind === Challenge::KIND_DIRECT && $challenge->opponentId !== $userId) {
                throw new PlayRefused('challenge.not_for_you');
            }
            if (!$this->challenges->take($challenge->id, $userId, $now)) {
                throw new PlayRefused('challenge.no_longer_open');
            }

            // Take it, start the game and tell the challenger, all in one transaction.
            [$whiteId, $blackId] = self::colours($challenge, $userId);
            $gameId = $this->games->start($whiteId, $blackId, $challenge->daysPerMove, $challenge->isRated, $challenge->startFen ?? '', $now, $challenge->timeControl, $nowMs);
            $this->challenges->setGame($challenge->id, $gameId);
            $this->notices->tellAboutChallenge($challenge->challengerId, Notices::CHALLENGE_ACCEPTED, $challenge->id, $gameId, $userId, $now);

            return $gameId;
        });
    }

    /******************************************
     * CHALLENGES: FIND AN INVITE BY ITS LINK *
     ******************************************/

    /** The waiting invite challenge for a link token, or null when it is unknown, used or expired. */
    public function findInvite(string $token, int $now): ?Challenge
    {
        if (preg_match('/^[0-9a-f]{32}$/', $token) !== 1) {
            return null;
        }
        $challenge = $this->challenges->findByInviteTokenHash(hash('sha256', $token));

        return $challenge !== null && $challenge->isWaiting($now) ? $challenge : null;
    }

    /***********************************
     * CHALLENGES: DECLINE A CHALLENGE *
     ***********************************/

    /** The receiver says no to a direct challenge. Refuses anyone else. */
    public function decline(int $challengeId, int $userId): void
    {
        $challenge = $this->challenges->find($challengeId);
        if ($challenge === null || $challenge->kind !== Challenge::KIND_DIRECT || $challenge->opponentId !== $userId) {
            throw new PlayRefused('challenge.not_for_you');
        }
        $this->challenges->close($challengeId, Challenge::STATE_DECLINED);
    }

    /**********************************
     * CHALLENGES: CANCEL A CHALLENGE *
     **********************************/

    /** The sender takes a challenge back. Refuses anyone else. */
    public function cancel(int $challengeId, int $userId): void
    {
        $challenge = $this->challenges->find($challengeId);
        if ($challenge === null || $challenge->challengerId !== $userId) {
            throw new PlayRefused('challenge.not_yours');
        }
        $this->challenges->close($challengeId, Challenge::STATE_CANCELLED);
    }

    /****************************
     * CHALLENGES: ONE-TAP PLAY *
     ****************************/

    /**
     * Pairs the player with whoever waits with the same pace and rated
     * setting, or opens a challenge for them when nobody does. Returns the
     * new game id, or the id of the challenge they now wait on.
     * $colour is the colour wanted ("white", "black" or "random"); a waiting
     * challenger who wants the same colour is skipped, and so are the
     * challenges in $skipChallengeIds (for example players outside the
     * chosen rating range).
     *
     * @param list<int> $skipChallengeIds (PHPStan strict code check)
     * @return array{game_id: int|null, challenge_id: int|null} (PHPStan strict code check)
     */
    public function quickPlay(
        int $userId,
        int $daysPerMove,
        bool $isRated,
        int $now,
        string $timeControl = '',
        ?int $nowMs = null,
        string $colour = Challenge::COLOUR_RANDOM,
        array $skipChallengeIds = [],
    ): array {
        $daysPerMove = $this->checkedDays($daysPerMove);
        $wantedControl = $this->checkedTimeControl($timeControl, $userId);
        $colour = self::checkedColour($colour);
        foreach ($this->challenges->waitingOpen($now) as $challenge) {
            $samePace = $wantedControl === null
                ? $challenge->timeControl === null && $challenge->daysPerMove === $daysPerMove
                : $challenge->timeControl === $wantedControl;
            if (!$samePace || $challenge->isRated !== $isRated) {
                continue;
            }
            // My own waiting challenge with this pace: keep waiting on it, no second one.
            if ($challenge->challengerId === $userId) {
                return ['game_id' => null, 'challenge_id' => $challenge->id];
            }
            // Both want the same colour, or the player does not want this opponent.
            $sameColourWanted = $colour !== Challenge::COLOUR_RANDOM && $challenge->colour === $colour;
            if ($sameColourWanted || in_array($challenge->id, $skipChallengeIds, true)) {
                continue;
            }
            try {
                return ['game_id' => $this->accept($challenge->id, $userId, $now, $nowMs), 'challenge_id' => null];
            } catch (PlayRefused) {
                // Someone else was first; try the next one.
                continue;
            }
        }

        return ['game_id' => null, 'challenge_id' => $this->createOpen($userId, $colour, $daysPerMove, $isRated, $now, $wantedControl ?? '')];
    }

    /*****************************************************
     * CHALLENGES: HOW LONG EACH KIND OF CHALLENGE WAITS *
     *****************************************************/

    /**
     * How many days an open, a direct and an invite challenge wait before
     * they expire: the admin's settings, kept within 1 to 365.
     *
     * @return array{open: int, direct: int, invite: int} (PHPStan strict code check)
     */
    public function waitDays(): array
    {
        return [
            'open' => $this->expiryDays('challenge.open_days', 7),
            'direct' => $this->expiryDays('challenge.direct_days', 14),
            'invite' => $this->expiryDays('challenge.invite_days', 7),
        ];
    }

    /*************************************
     * CHALLENGES: HIGHEST DAYS PER MOVE *
     *************************************/

    /** The admin's highest days per move. */
    public function maximumDays(): int
    {
        return $this->limits->maximumDays();
    }

    /***************************************
     * CHALLENGES: START POSITIONS ALLOWED *
     ***************************************/

    /** True when the admin lets players give a start position in direct and invite challenges. */
    public function isFenAllowed(): bool
    {
        return $this->settings->getBool('play.fen_in_direct', true);
    }

    /***********************************
     * CHALLENGES: CHECKS ON THE INPUT *
     ***********************************/

    /** The days per move, or refused when outside 1 to the admin's maximum. */
    private function checkedDays(int $daysPerMove): int
    {
        if ($daysPerMove < 1 || $daysPerMove > $this->maximumDays()) {
            throw new PlayRefused('challenge.days_out_of_range', ['max' => $this->maximumDays()]);
        }

        return $daysPerMove;
    }

    /**
     * The time control of a new timed challenge ("5+3"), or null for
     * correspondence (empty text). Refused when the admin does not allow it,
     * or the challenger already plays as many timed games as allowed.
     */
    private function checkedTimeControl(string $timeControl, int $challengerId): ?string
    {
        if (trim($timeControl) === '') {
            return null;
        }
        $control = $this->limits->checkedTimeControl($timeControl);
        $this->limits->checkLiveLimits([$challengerId]);

        return $control->text();
    }

    /** The start position as FEN, or null for the normal start; refused when not allowed or not playable. */
    private function checkedFen(string $startFen): ?string
    {
        if (trim($startFen) === '') {
            return null;
        }
        if (!$this->isFenAllowed()) {
            throw new PlayRefused('challenge.fen_not_allowed');
        }

        return Games::checkedStartPosition($startFen)->toFen();
    }

    /** The colour wanted, or "random" for anything unknown. */
    private static function checkedColour(string $colour): string
    {
        return in_array($colour, Challenge::COLOURS, true) ? $colour : Challenge::COLOUR_RANDOM;
    }

    /** How many days a kind of challenge waits: the admin's setting, kept within 1 to 365. */
    private function expiryDays(string $setting, int $default): int
    {
        return max(1, min(365, $this->settings->getInt($setting, $default)));
    }

    /**
     * White and black for a challenge: the challenger's colour choice, or a coin toss.
     *
     * @return array{int, int} (PHPStan strict code check)
     */
    private static function colours(Challenge $challenge, int $acceptingUserId): array
    {
        $challengerPlaysWhite = match ($challenge->colour) {
            Challenge::COLOUR_WHITE => true,
            Challenge::COLOUR_BLACK => false,
            default => random_int(0, 1) === 1,
        };

        return $challengerPlaysWhite ? [$challenge->challengerId, $acceptingUserId] : [$acceptingUserId, $challenge->challengerId];
    }
}
