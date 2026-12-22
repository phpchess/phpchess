<?php

/**************************
 * ONE USER'S PREFERENCES *
 **************************/

declare(strict_types=1);

namespace PhpChess\Domain\Identity;

/**
 * One user's preferences: language, colour scheme, board, pieces, email notices.
 *
 * The lists of allowed values live here, so the preferences page, the
 * repository and the tests all use the same ones. The board and piece
 * choices are stored now and used by the board.
 *
 * Used by PageRenderer, GamesController, PreferencesController,
 * PreferenceRepository and Services.
 */
final class Preferences
{
    /** "auto" follows the phone's or computer's light/dark setting. */
    public const array COLOUR_SCHEMES = ['auto', 'light', 'dark'];

    public const array BOARD_THEMES = ['green', 'brown', 'blue', 'grey'];

    public const array PIECE_SETS = ['standard'];

    /** How long computer players wait before moving; the times are in computer-opponent.js. */
    public const array COMPUTER_DELAYS = ['none', 'short', 'normal', 'long'];

    /** The move list beside replay boards: auto shows it on wide screens only. */
    public const array MOVE_LISTS = ['auto', 'show', 'hide'];

    /** Where the review's tutor sits: in a row above or below the board. */
    public const array REVIEW_TUTOR_PLACES = ['above', 'below'];

    /** The move speed, in tenths of a second: 0 to 3 seconds, default 1 second. */
    public const int MOVE_SPEED_MOST = 30;
    public const int MOVE_SPEED_DEFAULT = 10;

    public function __construct(
        public readonly string $language = 'en',
        public readonly string $colourScheme = 'auto',
        public readonly string $boardTheme = 'green',
        public readonly string $pieceSet = 'standard',
        public readonly bool $emailNotices = true,
    ) {
    }

    /*************************
     * PREFERENCES: DEFAULTS *
     *************************/

    /** The defaults for someone without saved preferences (a visitor, a new account). */
    public static function defaults(): self
    {
        return new self();
    }
}
