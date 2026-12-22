<?php

/******************************
 * ONE PLAYER OF A TOURNAMENT *
 ******************************/

declare(strict_types=1);

namespace PhpChess\Domain\Tournament;

/**
 * Built by TournamentRepository from the tournament_players table. One player
 * of a tournament: their seed, their division (League) and whether they still
 * play. The seed orders the players, 1 being the strongest. It is set from the
 * rating when the tournament starts, or by the organiser in the League editor.
 */
final class TournamentPlayer
{
    public const string STATE_ACTIVE = 'active';
    /** Withdrew; games already played count, the rest are forfeits. */
    public const string STATE_WITHDRAWN = 'withdrawn';
    /** Withdrew from a Round Robin or League before half of it: all their games are removed. */
    public const string STATE_REMOVED = 'removed';

    public function __construct(
        public readonly int $tournamentId,
        public readonly int $userId,
        public readonly string $username,
        public readonly string $state,
        public readonly int $seed,
        public readonly int $division,
        public readonly int $rating,
        public readonly int $joinedRound,
        public readonly ?int $withdrawnRound,
        public readonly bool $isComputer,
        public readonly bool $isGuest,
    ) {
    }

    /************************************
     * TOURNAMENT PLAYER: STILL PLAYING *
     ************************************/

    /**
     * True while the player has not withdrawn or been removed.
     */
    public function isActive(): bool
    {
        return $this->state === self::STATE_ACTIVE;
    }
}
