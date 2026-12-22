<?php

/******************************
 * THE USER_PREFERENCES TABLE *
 ******************************/

declare(strict_types=1);

namespace PhpChess\Infra\Identity;

use PhpChess\Domain\Identity\Preferences;
use PhpChess\Infra\Repository;

/**
 * The user_preferences table.
 *
 * Owns the table "user_preferences". An account without a row has the
 * defaults (Preferences::defaults()).
 *
 * Used by MoveEmails, NotificationChoices, Kernel and Services.
 */
final class PreferenceRepository extends Repository
{
    /****************************************
     * PREFERENCE REPOSITORY: FIND FOR USER *
     ****************************************/

    /** The member's preferences; the defaults when nothing is stored. */
    public function findForUser(int $userId): Preferences
    {
        $row = $this->database->fetchRow(
            'SELECT language, colour_scheme, board_theme, piece_set, email_notices FROM '
            . $this->table('user_preferences') . ' WHERE user_id = ?',
            [$userId],
        );
        if ($row === null) {
            return Preferences::defaults();
        }

        return new Preferences(
            language: self::text($row['language']),
            colourScheme: self::text($row['colour_scheme']),
            boardTheme: self::text($row['board_theme']),
            pieceSet: self::text($row['piece_set']),
            emailNotices: (int) self::text($row['email_notices']) === 1,
        );
    }

    /*******************************
     * PREFERENCE REPOSITORY: SAVE *
     *******************************/

    /** Saves language, colours, board, pieces and email notices. */
    public function save(int $userId, Preferences $preferences): void
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('user_preferences')
            . ' (user_id, language, colour_scheme, board_theme, piece_set, email_notices, updated_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(3))'
            . ' ON DUPLICATE KEY UPDATE language = VALUES(language), colour_scheme = VALUES(colour_scheme),'
            . ' board_theme = VALUES(board_theme), piece_set = VALUES(piece_set),'
            . ' email_notices = VALUES(email_notices), updated_at = VALUES(updated_at)',
            [
                $userId,
                $preferences->language,
                $preferences->colourScheme,
                $preferences->boardTheme,
                $preferences->pieceSet,
                $preferences->emailNotices ? 1 : 0,
            ],
        );
    }

    /*****************************************
     * PREFERENCE REPOSITORY: MOVE EMAIL FOR *
     *****************************************/

    /** The player's move-email choice; '' means "the site's default". */
    public function moveEmailFor(int $userId): string
    {
        $value = $this->database->fetchValue('SELECT move_email FROM ' . $this->table('user_preferences') . ' WHERE user_id = ?', [$userId]);

        return self::text($value);
    }

    /******************************************
     * PREFERENCE REPOSITORY: SAVE MOVE EMAIL *
     ******************************************/

    /** Saves when the member wants move emails. */
    public function saveMoveEmail(int $userId, string $mode): void
    {
        $this->ensureRow($userId);
        $this->database->run('UPDATE ' . $this->table('user_preferences') . ' SET move_email = ? WHERE user_id = ?', [$mode, $userId]);
    }

    /***********************************************
     * PREFERENCE REPOSITORY: NOTIFICATION CHOICES *
     ***********************************************/

    /**
     * The notification choices: per kind push, email or none; the
     * quiet hours (whole hours, null when none); the time zone they are in.
     *
     * @return array{games: string, challenges: string, messages: string, quiet_from: int|null, quiet_until: int|null, time_zone: string} (PHPStan strict code check)
     */
    public function notificationChoices(int $userId): array
    {
        $row = $this->database->fetchRow(
            'SELECT notify_games, notify_challenges, notify_messages, quiet_from, quiet_until, time_zone FROM '
            . $this->table('user_preferences') . ' WHERE user_id = ?',
            [$userId],
        );

        return [
            'games' => self::text($row['notify_games'] ?? 'email'),
            'challenges' => self::text($row['notify_challenges'] ?? 'email'),
            'messages' => self::text($row['notify_messages'] ?? 'email'),
            'quiet_from' => is_numeric($row['quiet_from'] ?? null) ? (int) $row['quiet_from'] : null,
            'quiet_until' => is_numeric($row['quiet_until'] ?? null) ? (int) $row['quiet_until'] : null,
            'time_zone' => self::text($row['time_zone'] ?? 'UTC'),
        ];
    }

    /****************************************************
     * PREFERENCE REPOSITORY: SAVE NOTIFICATION CHOICES *
     ****************************************************/

    /**
     * Saves what the member wants to be told about.
     *
     * @param array{games: string, challenges: string, messages: string, quiet_from: int|null, quiet_until: int|null, time_zone: string} $choices (PHPStan strict code check)
     */
    public function saveNotificationChoices(int $userId, array $choices): void
    {
        $this->ensureRow($userId);
        $this->database->run(
            'UPDATE ' . $this->table('user_preferences')
            . ' SET notify_games = ?, notify_challenges = ?, notify_messages = ?, quiet_from = ?, quiet_until = ?, time_zone = ? WHERE user_id = ?',
            [$choices['games'], $choices['challenges'], $choices['messages'], $choices['quiet_from'], $choices['quiet_until'], $choices['time_zone'], $userId],
        );
    }

    /******************************************
     * PREFERENCE REPOSITORY: DELETE FOR USER *
     ******************************************/

    /** Removes a member's preferences (account deletion). */
    public function deleteForUser(int $userId): void
    {
        $this->database->run('DELETE FROM ' . $this->table('user_preferences') . ' WHERE user_id = ?', [$userId]);
    }

    /****************************************
     * PREFERENCE REPOSITORY: PLAY DEFAULTS *
     ****************************************/

    /**
     * The remembered settings of the "Play" button.
     *
     * @return array{days_per_move: int, rated: bool} (PHPStan strict code check)
     */
    public function playDefaults(int $userId): array
    {
        $row = $this->database->fetchRow(
            'SELECT play_days_per_move, play_rated FROM ' . $this->table('user_preferences') . ' WHERE user_id = ?',
            [$userId],
        );
        if ($row === null) {
            return ['days_per_move' => 3, 'rated' => true];
        }

        return ['days_per_move' => (int) self::text($row['play_days_per_move']), 'rated' => (int) self::text($row['play_rated']) === 1];
    }

    /*********************************************
     * PREFERENCE REPOSITORY: SAVE PLAY DEFAULTS *
     *********************************************/

    /** Saves the choices a new game starts with. */
    public function savePlayDefaults(int $userId, int $daysPerMove, bool $isRated): void
    {
        $this->ensureRow($userId);
        $this->database->run(
            'UPDATE ' . $this->table('user_preferences') . ' SET play_days_per_move = ?, play_rated = ? WHERE user_id = ?',
            [$daysPerMove, $isRated ? 1 : 0, $userId],
        );
    }

    /****************************************
     * PREFERENCE REPOSITORY: STRENGTH TEST *
     ****************************************/

    /**
     * The strength test status: the band found (null before any test), when
     * the last test ended (null: never) and whether the pop-up was shown.
     *
     * @return array{band: string|null, tested_at: string|null, offered: bool} (PHPStan strict code check)
     */
    public function strengthTest(int $userId): array
    {
        $row = $this->database->fetchRow(
            'SELECT strength_band, strength_tested_at, strength_test_offered FROM ' . $this->table('user_preferences') . ' WHERE user_id = ?',
            [$userId],
        );

        return [
            'band' => isset($row['strength_band']) ? self::text($row['strength_band']) : null,
            'tested_at' => isset($row['strength_tested_at']) ? self::text($row['strength_tested_at']) : null,
            'offered' => (int) self::text($row['strength_test_offered'] ?? 0) === 1,
        ];
    }

    /*****************************************************
     * PREFERENCE REPOSITORY: MARK STRENGTH TEST OFFERED *
     *****************************************************/

    /** Remembers that the first-login pop-up was shown, so it shows only once. */
    public function markStrengthTestOffered(int $userId): void
    {
        $this->ensureRow($userId);
        $this->database->run('UPDATE ' . $this->table('user_preferences') . ' SET strength_test_offered = 1 WHERE user_id = ?', [$userId]);
    }

    /****************************************************
     * PREFERENCE REPOSITORY: SAVE STRENGTH TEST RESULT *
     ****************************************************/

    /** Saves the band the strength test found. */
    public function saveStrengthTestResult(int $userId, string $band): void
    {
        $this->ensureRow($userId);
        $this->database->run(
            'UPDATE ' . $this->table('user_preferences') . ' SET strength_band = ?, strength_tested_at = UTC_TIMESTAMP(3), strength_test_offered = 1 WHERE user_id = ?',
            [$band, $userId],
        );
    }

    /*****************************************
     * PREFERENCE REPOSITORY: COMPUTER DELAY *
     *****************************************/

    /** The computer players' move delay the member chose: none, short, normal or long. */
    public function computerDelay(int $userId): string
    {
        $value = self::text($this->database->fetchValue('SELECT computer_delay FROM ' . $this->table('user_preferences') . ' WHERE user_id = ?', [$userId]));

        return $value === '' ? 'normal' : $value;
    }

    /**********************************************
     * PREFERENCE REPOSITORY: SAVE COMPUTER DELAY *
     **********************************************/

    /** Saves how long the computer waits before it moves. */
    public function saveComputerDelay(int $userId, string $delay): void
    {
        $this->ensureRow($userId);
        $this->database->run('UPDATE ' . $this->table('user_preferences') . ' SET computer_delay = ? WHERE user_id = ?', [$delay, $userId]);
    }

    /************************************
     * PREFERENCE REPOSITORY: MOVE LIST *
     ************************************/

    /**
     * Whether replay pages show the move list: auto, show or hide.
     * "auto" too while migration 21 has not run yet, so every page still
     * works before the update.
     */
    public function moveList(int $userId): string
    {
        try {
            $value = self::text($this->database->fetchValue('SELECT move_list FROM ' . $this->table('user_preferences') . ' WHERE user_id = ?', [$userId]));
        } catch (\PDOException) {
            return 'auto';
        }

        return $value === '' ? 'auto' : $value;
    }

    /*****************************************
     * PREFERENCE REPOSITORY: SAVE MOVE LIST *
     *****************************************/

    /** Saves how the move list is shown. */
    public function saveMoveList(int $userId, string $moveList): void
    {
        $this->ensureRow($userId);
        $this->database->run('UPDATE ' . $this->table('user_preferences') . ' SET move_list = ? WHERE user_id = ?', [$moveList, $userId]);
    }

    /*********************************************
     * PREFERENCE REPOSITORY: REVIEW TUTOR PLACE *
     *********************************************/

    /**
     * Where the review's tutor sits: above or below the board.
     * "above" too while migration 22 has not run yet.
     */
    public function reviewTutorPlace(int $userId): string
    {
        try {
            $value = self::text($this->database->fetchValue('SELECT review_tutor FROM ' . $this->table('user_preferences') . ' WHERE user_id = ?', [$userId]));
        } catch (\PDOException) {
            return 'above';
        }

        return $value === '' ? 'above' : $value;
    }

    /**************************************************
     * PREFERENCE REPOSITORY: SAVE REVIEW TUTOR PLACE *
     **************************************************/

    /** Saves where the review shows its tutor. */
    public function saveReviewTutorPlace(int $userId, string $place): void
    {
        $this->ensureRow($userId);
        $this->database->run('UPDATE ' . $this->table('user_preferences') . ' SET review_tutor = ? WHERE user_id = ?', [$place, $userId]);
    }

    /*************************************
     * PREFERENCE REPOSITORY: MOVE SPEED *
     *************************************/

    /**
     * The move speed in tenths of a second, 0 to 30.
     * The default too while migration 23 has not run yet.
     */
    public function moveSpeed(int $userId): int
    {
        try {
            $value = $this->database->fetchValue('SELECT move_speed FROM ' . $this->table('user_preferences') . ' WHERE user_id = ?', [$userId]);
        } catch (\PDOException) {
            return Preferences::MOVE_SPEED_DEFAULT;
        }

        return is_numeric($value) ? (int) $value : Preferences::MOVE_SPEED_DEFAULT;
    }

    /******************************************
     * PREFERENCE REPOSITORY: SAVE MOVE SPEED *
     ******************************************/

    /** Saves how fast pieces move, in tenths. */
    public function saveMoveSpeed(int $userId, int $tenths): void
    {
        $this->ensureRow($userId);
        $this->database->run('UPDATE ' . $this->table('user_preferences') . ' SET move_speed = ? WHERE user_id = ?', [$tenths, $userId]);
    }

    /**********************************
     * PREFERENCE REPOSITORY: HELPERS *
     **********************************/

    /** Makes the user's row with the defaults, if there is none yet. */
    private function ensureRow(int $userId): void
    {
        $this->database->run(
            'INSERT IGNORE INTO ' . $this->table('user_preferences') . ' (user_id, updated_at) VALUES (?, UTC_TIMESTAMP(3))',
            [$userId],
        );
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
