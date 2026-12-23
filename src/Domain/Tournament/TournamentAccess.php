<?php

/*************************************
 * WHO MAY DO WHAT WITH A TOURNAMENT *
 *************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Tournament;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Identity\User;
use PhpChess\Infra\Tournament\TournamentRepository;

/**
 * Asked by the tournament pages before a service runs, by the services again
 * where it protects data, and by the game pages for the games of a closed
 * tournament.
 *
 *   - Create: admins, and members an admin allowed to organise.
 *   - Manage: admins, the creator and the co-organisers.
 *   - See and watch: every member for an open tournament; only its players
 *     and organisers (and admins) for a closed one.
 */
final class TournamentAccess
{
    public function __construct(
        private readonly TournamentRepository $tournaments, // the tournaments, tournament_organisers and tournament_players tables
    ) {
    }

    /**********************************************
     * TOURNAMENT ACCESS: MAY CREATE A TOURNAMENT *
     **********************************************/

    /**
     * True for admins and for members an admin allowed to organise.
     */
    public function mayCreate(User $user): bool
    {
        return $user->isAdmin() || $this->tournaments->canOrganise($user->id);
    }

    /**********************************************
     * TOURNAMENT ACCESS: MAY MANAGE A TOURNAMENT *
     **********************************************/

    /**
     * True for admins, the creator and the co-organisers.
     */
    public function mayManage(Tournament $tournament, User $user): bool
    {
        if ($user->isAdmin() || $tournament->createdBy === $user->id) {
            return true;
        }

        return in_array($user->id, $this->tournaments->organiserIds($tournament->id), true);
    }

    /*******************************************
     * TOURNAMENT ACCESS: MUST BE AN ORGANISER *
     *******************************************/

    /**
     * Stops with ActionRefused when the member may not manage the tournament.
     */
    public function checkManager(Tournament $tournament, User $user): void
    {
        if (!$this->mayManage($tournament, $user)) {
            throw new ActionRefused('tournament.not_allowed');
        }
    }

    /********************************************
     * TOURNAMENT ACCESS: PLAYS IN A TOURNAMENT *
     ********************************************/

    /**
     * True when the member is on the tournament's player list.
     */
    public function isPlayer(Tournament $tournament, int $userId): bool
    {
        foreach ($this->tournaments->players($tournament->id) as $player) {
            if ($player->userId === $userId) {
                return true;
            }
        }

        return false;
    }

    /*******************************************
     * TOURNAMENT ACCESS: MAY SEE A TOURNAMENT *
     *******************************************/

    /**
     * May this member see the tournament page and watch its games?
     */
    public function maySee(Tournament $tournament, User $user): bool
    {
        if (!$tournament->isClosed()) {
            return true;
        }

        return $this->mayManage($tournament, $user) || $this->isPlayer($tournament, $user->id);
    }

    /***************************************
     * TOURNAMENT ACCESS: MAY WATCH A GAME *
     ***************************************/

    /**
     * For the game pages: may this member watch this game? True for games
     * outside tournaments (the normal rules apply then).
     */
    public function mayWatchGame(int $gameId, User $user): bool
    {
        $tournamentId = $this->tournaments->tournamentIdOfGame($gameId);
        if ($tournamentId === null) {
            return true;
        }
        $tournament = $this->tournaments->find($tournamentId);

        return $tournament === null || $this->maySee($tournament, $user);
    }
}
