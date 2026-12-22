<?php

/*************
 * GAME CHAT *
 *************/

declare(strict_types=1);

namespace PhpChess\Domain\Community;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Play\Game;
use PhpChess\Infra\Community\GameChatRepository;
use PhpChess\Infra\System\SettingsRepository;

/**
 * Game chat: off, fixed phrases only, or free text.
 *
 * The "game chat" switch turns it on or off for the whole site. The
 * admin chooses the kind on the community settings page (setting
 * "game_chat.mode"): "phrases" (the default, good for schools) offers only
 * the fixed phrases from the language file, "free" allows any text, which
 * the word filter cleans. Only the two players write, and only while
 * the game runs; anyone who may watch the game reads. Games against
 * the computer have no chat at all (GameController).
 *
 * Used by CommunityAdminController, GameController and Services.
 */
final class GameChat
{
    public const string MODE_PHRASES = 'phrases';
    public const string MODE_FREE = 'free';
    public const array MODES = [self::MODE_PHRASES, self::MODE_FREE];

    /** The fixed phrases, as language keys "chat.phrase.<name>". */
    public const array PHRASES = ['hello', 'good_luck', 'thanks', 'well_played', 'good_game', 'oops', 'think', 'bye'];

    public const int MAX_LENGTH = 300;

    public function __construct(
        private readonly GameChatRepository $chat, // chat lines beside a game (game_chat table)
        private readonly SettingsRepository $settings, // reads and writes the site settings (settings table)
        private readonly WordFilter $wordFilter, // refuses banned words
    ) {
    }

    /*******************
     * GAME CHAT: MODE *
     *******************/

    /** The admin's chat mode; an unknown value counts as ready-made phrases. */
    public function mode(): string
    {
        $mode = $this->settings->getString('game_chat.mode', self::MODE_PHRASES);

        return in_array($mode, self::MODES, true) ? $mode : self::MODE_PHRASES;
    }

    /******************
     * GAME CHAT: SAY *
     ******************/

    /**
     * Adds a line. In phrase mode $text must be a phrase name, stored as
     * "phrase:<name>" so every reader sees it in their own language.
     */
    public function say(Game $game, int $userId, string $text, int $now): void
    {
        if (!$game->isPlayer($userId)) {
            throw new ActionRefused('chat.players_only');
        }
        // A finished game's chat is closed: it can be read, not added to.
        if (!$game->isRunning()) {
            throw new ActionRefused('chat.game_over');
        }
        if ($this->mode() === self::MODE_PHRASES) {
            if (!in_array($text, self::PHRASES, true)) {
                throw new ActionRefused('chat.phrases_only');
            }
            $this->chat->add($game->id, $userId, 'phrase:' . $text, $now);

            return;
        }

        $text = trim($text);
        if ($text === '' || mb_strlen($text) > self::MAX_LENGTH) {
            throw new ActionRefused('chat.bad_length', ['max' => self::MAX_LENGTH]);
        }
        $this->chat->add($game->id, $userId, $this->wordFilter->forPost($text), $now);
    }

    /********************
     * GAME CHAT: LINES *
     ********************/

    /**
     * The chat lines of a game, oldest first.
     *
     * @return list<array{id: int, user_id: int, username: string, body: string, created_at: string}> (PHPStan strict code check)
     */
    public function lines(int $gameId): array
    {
        return $this->chat->forGame($gameId);
    }
}
