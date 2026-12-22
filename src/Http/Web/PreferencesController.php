<?php

/***************************************
 * THE LOGGED-IN MEMBER'S OWN SETTINGS *
 ***************************************/

declare(strict_types=1);

namespace PhpChess\Http\Web;

use PhpChess\Domain\Review\Tutor;
use PhpChess\Domain\Identity\AccountRefused;
use PhpChess\Domain\Identity\PasswordRules;
use PhpChess\Domain\Identity\Preferences;
use PhpChess\Domain\Identity\User;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use LogicException;
use PhpChess\Kernel\Services;

/**
 * The logged-in member's own settings: preferences and password.
 *
 * Addresses (Routes.php), members only:
 *   GET/POST /account/preferences   language, light/dark, board, pieces, email notices, move emails
 *   GET/POST /account/password      change the password (the old one is asked for)
 *
 * Called by the router.
 */
final class PreferencesController
{
    public function __construct(
        private readonly Services $services // every service of the site, built on first use
    ) {
    }

    /********************************************
     * PREFERENCES CONTROLLER: SHOW PREFERENCES *
     ********************************************/

    /** Answers GET /account/preferences. */
    public function showPreferences(Request $request): Response
    {
        $user = $this->currentUser();

        return $this->services->pages()->render($request, 'account/preferences', $this->text('preferences.title'), [
            'preferences' => $this->services->preferenceRepository()->findForUser($user->id),
            'languages' => $this->services->translator()->availableLanguages(),
            'moveEmailModes' => $this->services->moveEmails()->allowedModes(),
            'moveEmail' => $this->services->moveEmails()->modeFor($user->id),
            'computerDelay' => $this->services->preferenceRepository()->computerDelay($user->id),
            'moveList' => $this->services->preferenceRepository()->moveList($user->id),
            'reviewTutorPlace' => $this->services->preferenceRepository()->reviewTutorPlace($user->id),
            'moveSpeed' => $this->services->preferenceRepository()->moveSpeed($user->id),
            // The review's tutor: shown only when players may choose.
            'tutorChoice' => (new Tutor($this->services->settings()))->playersMayChoose() ? (new Tutor($this->services->settings()))->ownPickOf($user->id) : null,
        ]);
    }

    /********************************************
     * PREFERENCES CONTROLLER: SAVE PREFERENCES *
     ********************************************/

    /** Answers POST /account/preferences. */
    public function savePreferences(Request $request): Response
    {
        $user = $this->currentUser();
        $languages = $this->services->translator()->availableLanguages();

        // Only values from the fixed lists are kept; anything else falls back to the default.
        $preferences = new Preferences(
            language: self::oneOf($request->formValue('language'), $languages, 'en'),
            colourScheme: self::oneOf($request->formValue('colour_scheme'), Preferences::COLOUR_SCHEMES, 'auto'),
            boardTheme: self::oneOf($request->formValue('board_theme'), Preferences::BOARD_THEMES, 'green'),
            pieceSet: self::oneOf($request->formValue('piece_set'), Preferences::PIECE_SETS, 'standard'),
            emailNotices: $request->formValue('email_notices') === 'yes',
        );
        $this->services->preferenceRepository()->save($user->id, $preferences);
        // How move and challenge emails arrive, among the modes the admin allows.
        $moveEmail = $request->formValue('move_email');
        if (in_array($moveEmail, $this->services->moveEmails()->allowedModes(), true)) {
            $this->services->preferenceRepository()->saveMoveEmail($user->id, $moveEmail);
        }

        $this->services->preferenceRepository()->saveComputerDelay(
            $user->id,
            self::oneOf($request->formValue('computer_delay'), Preferences::COMPUTER_DELAYS, 'normal'),
        );
        $this->services->preferenceRepository()->saveMoveList(
            $user->id,
            self::oneOf($request->formValue('move_list'), Preferences::MOVE_LISTS, 'auto'),
        );
        $this->services->preferenceRepository()->saveReviewTutorPlace(
            $user->id,
            self::oneOf($request->formValue('review_tutor'), Preferences::REVIEW_TUTOR_PLACES, 'above'),
        );
        // The slider sends seconds with one decimal ("1.5"); kept as tenths, 0 to 30.
        $seconds = $request->formValue('move_speed');
        $tenths = is_numeric($seconds) ? (int) round((float) $seconds * 10) : Preferences::MOVE_SPEED_DEFAULT;
        $this->services->preferenceRepository()->saveMoveSpeed($user->id, max(0, min(Preferences::MOVE_SPEED_MOST, $tenths)));

        return $this->services->pages()->redirectWithMessage($request, '/account/preferences', 'success', $this->text('preferences.saved'));
    }

    /**********************************************
     * PREFERENCES CONTROLLER: SHOW PASSWORD FORM *
     **********************************************/

    /** Answers GET /account/password. */
    public function showPasswordForm(Request $request): Response
    {
        return $this->services->pages()->render($request, 'account/password', $this->text('password.title'), ['error' => '']);
    }

    /*******************************************
     * PREFERENCES CONTROLLER: CHANGE PASSWORD *
     *******************************************/

    /** Answers POST /account/password. */
    public function changePassword(Request $request): Response
    {
        $user = $this->currentUser();
        $logins = $this->services->loginService();

        try {
            if (!$logins->isPasswordRight($user->id, $request->formValue('old_password'))) {
                throw new AccountRefused('password.old_wrong');
            }
            PasswordRules::checkNewPassword($request->formValue('password'), $request->formValue('password_again'), $user->username);
        } catch (AccountRefused $refusal) {
            return $this->services->pages()->render($request, 'account/password', $this->text('password.title'), [
                'error' => $this->text($refusal->languageKey, $refusal->values),
            ], 422);
        }

        $this->services->users()->setPasswordHash($user->id, PasswordRules::hash($request->formValue('password')));
        // Other devices that were remembered must log in with the new password.
        $logins->forgetAllDevices($user->id);

        return $this->services->pages()->redirectWithMessage($request, '/account/preferences', 'success', $this->text('password.changed'));
    }

    /***********************************
     * PREFERENCES CONTROLLER: HELPERS *
     ***********************************/

    /** The logged-in user; the route is for members only, so there always is one. */
    private function currentUser(): User
    {
        $user = $this->services->authentication()->currentUser();
        if ($user === null) {
            throw new LogicException('A members-only route ran without a logged-in user.');
        }

        return $user;
    }

    /**
     * @param list<string> $allowed (PHPStan strict code check)
     */
    private static function oneOf(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * @param array<string, string|int> $values (PHPStan strict code check)
     */
    private function text(string $key, array $values = []): string
    {
        return $this->services->translator()->text($key, $values);
    }

    /**************************************
     * PREFERENCES CONTROLLER: SAVE TUTOR *
     **************************************/

    /** POST /account/tutor: the player's own tutor, 0 for the site's. */
    public function saveTutor(Request $request): Response
    {
        $user = $this->services->authentication()->currentUser();
        $tutor = new Tutor($this->services->settings());
        if ($user !== null && $tutor->playersMayChoose()) {
            $tutor->saveOwnPick($user->id, (int) $request->formValue('tutor'));
        }

        return $this->services->pages()->redirectWithMessage($request, '/account/preferences', 'success', $this->text('tutor.saved'));
    }
}
