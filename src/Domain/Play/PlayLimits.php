<?php

/*********************************
 * THE ADMIN'S LIMITS ON PLAYING *
 *********************************/

declare(strict_types=1);

namespace PhpChess\Domain\Play;

use PhpChess\Infra\Play\GameRepository;
use PhpChess\Infra\System\SettingsRepository;

/**
 * Called by Games, GamePace, Challenges, the computer games, tournaments
 * and the pages that show the rules. Reads the admin's limits from the
 * settings and checks a new game against them: which time controls
 * players may choose, the highest days per move, and how many timed games
 * may run at once on the site and per player.
 */
final class PlayLimits
{
    // Timed play: the defaults of the admin's limits.
    public const int DEFAULT_MAX_LIVE_GAMES = 30;
    public const int DEFAULT_MAX_LIVE_GAMES_PER_PLAYER = 1;

    public function __construct(
        private readonly GameRepository $games,          // counts the running timed games (games table)
        private readonly SettingsRepository $settings,   // the admin's limits (settings table)
    ) {
    }

    /*************************************************
     * PLAY LIMITS: TIME CONTROLS PLAYERS MAY CHOOSE *
     *************************************************/

    /**
     * The time controls players may choose now, fastest first: those at or
     * above the admin's floor.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public function allowedTimeControls(): array
    {
        return TimeControl::allowed($this->settings->getString('play.min_time_control', TimeControl::DEFAULT_FLOOR));
    }

    /*********************************************
     * PLAY LIMITS: MOST TIMED GAMES ON THE SITE *
     *********************************************/

    /** The admin's limit on timed games running at once on the whole site. */
    public function maxLiveGames(): int
    {
        return max(1, $this->settings->getInt('play.max_live_games', self::DEFAULT_MAX_LIVE_GAMES));
    }

    /********************************************
     * PLAY LIMITS: MOST TIMED GAMES PER PLAYER *
     ********************************************/

    /** The admin's limit on timed games one player may have running at once. */
    public function maxLiveGamesPerPlayer(): int
    {
        return max(1, $this->settings->getInt('play.max_live_games_per_player', self::DEFAULT_MAX_LIVE_GAMES_PER_PLAYER));
    }

    /**************************************
     * PLAY LIMITS: HIGHEST DAYS PER MOVE *
     **************************************/

    /** The admin's highest days per move. */
    public function maximumDays(): int
    {
        return Clocks::limitDays($this->settings->getInt('play.max_days_per_move', Clocks::DEFAULT_MAX_DAYS), Clocks::HIGHEST_ALLOWED_DAYS);
    }

    /*************************************
     * PLAY LIMITS: CHECK A TIME CONTROL *
     *************************************/

    /** Reads a time control ("5+3") players may choose now; refuses any other. */
    public function checkedTimeControl(string $text): TimeControl
    {
        $control = TimeControl::fromText(trim($text));
        if ($control === null || !in_array($control->text(), $this->allowedTimeControls(), true)) {
            throw new PlayRefused('play.time_control_not_allowed');
        }

        return $control;
    }

    /*******************************************
     * PLAY LIMITS: CHECK THE LIVE-GAME LIMITS *
     *******************************************/

    /**
     * Refuses a new timed game when the site or one of the players is at the
     * admin's limit.
     *
     * @param list<int> $playerIds (PHPStan strict code check)
     */
    public function checkLiveLimits(array $playerIds): void
    {
        if ($this->games->countRunningTimed() >= $this->maxLiveGames()) {
            throw new PlayRefused('play.live_games_full', ['max' => $this->maxLiveGames()]);
        }
        foreach ($playerIds as $playerId) {
            if ($this->games->countRunningTimedOf($playerId) >= $this->maxLiveGamesPerPlayer()) {
                throw new PlayRefused('play.live_game_limit', ['max' => $this->maxLiveGamesPerPlayer()]);
            }
        }
    }
}
