<?php

/*************************
 * THE MEMBER'S OWN DATA *
 *************************/

declare(strict_types=1);

namespace PhpChess\Domain\Identity;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Community\Avatars;
use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Play\GameEndings;
use PhpChess\Infra\Identity\OwnDataRepository;
use PhpChess\Infra\Identity\UserRepository;
use PhpChess\Infra\Play\GameRepository;

/**
 * The member's own data: a full export, and deleting the account.
 *
 * The export is one JSON file with every row stored about the member
 * (OwnDataRepository lists the tables); secrets such as password hashes
 * are left out. Deleting asks for the password, resigns the running games
 * (so the opponents are not left waiting), removes the uploaded avatar and
 * every personal row, and turns the account into "deleted-<id>" with no
 * email, so the finished games stay for the opponents without a name.
 * The last active admin can't delete their account.
 *
 * Used by Services.
 */
final class OwnData
{
    public function __construct(
        private readonly OwnDataRepository $ownData, // a member's own data, for export and deletion
        private readonly UserRepository $users, // finds and changes accounts (users table)
        private readonly GameRepository $gameRepository, // the games and their moves (games and moves tables)
        private readonly GameEndings $endings, // ends a game and writes its result (games, ratings, notices and tournament_pairings tables)
        private readonly Avatars $avatars, // the profile pictures
    ) {
    }

    /*************************
     * OWN DATA: EXPORT JSON *
     *************************/

    /** Everything stored about the member, as pretty JSON. */
    public function exportJson(int $userId, int $now): string
    {
        $data = ['exported_at' => gmdate('Y-m-d H:i:s', $now) . ' UTC'] + $this->ownData->export($userId);

        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /****************************
     * OWN DATA: DELETE ACCOUNT *
     ****************************/

    /** Deletes the account after checking the password; throws ActionRefused otherwise. */
    public function deleteAccount(User $user, string $password, int $now): void
    {
        if (!password_verify($password, $this->users->passwordHashFor($user->id))) {
            throw new ActionRefused('own_data.wrong_password');
        }
        if ($user->isAdmin() && $this->users->countActiveAdmins() <= 1) {
            throw new ActionRefused('own_data.last_admin');
        }

        foreach ($this->gameRepository->listForPlayer($user->id, Game::STATE_RUNNING) as $game) {
            $this->endings->resign($game->id, $user->id, $now);
        }
        $this->avatars->deleteUpload($user->id);
        $this->ownData->deleteAndAnonymise($user->id);
    }
}
