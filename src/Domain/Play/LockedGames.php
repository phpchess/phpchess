<?php

/**************************************
 * LOCK A GAME FOR ONE OF ITS PLAYERS *
 **************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

use PhpChess\Infra\Play\GameRepository;

/**
 * Used by Games, GameEndings and GamePace inside their transactions. Every
 * player action starts the same way: read the game row locked (SELECT ...
 * FOR UPDATE) and refuse anyone who is not one of its two players. Doing
 * it here keeps that check the same everywhere.
 */
final class LockedGames
{
    public function __construct(
        private readonly GameRepository $games, // the games table
    ) {
    }

    /*********************************
     * LOCKED GAMES: A PLAYER'S GAME *
     *********************************/

    /** The game, locked, for one of its players. Refuses everyone else. */
    public function forPlayer(int $gameId, int $userId): Game
    {
        $game = $this->games->findForUpdate($gameId);
        if ($game === null || !$game->isPlayer($userId)) {
            throw new PlayRefused('play.not_your_game');
        }

        return $game;
    }

    /*****************************************
     * LOCKED GAMES: A PLAYER'S RUNNING GAME *
     *****************************************/

    /** The game, locked, for one of its players while it runs. Refuses everyone else and a game that is over. */
    public function runningForPlayer(int $gameId, int $userId): Game
    {
        $game = $this->forPlayer($gameId, $userId);
        if (!$game->isRunning()) {
            throw new PlayRefused('play.game_over');
        }

        return $game;
    }
}
