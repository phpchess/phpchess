<?php

declare(strict_types=1);

namespace PhpChess\Domain\Review;

use PhpChess\Infra\System\SettingsRepository;

/**
 * The tutor who presents the review (A149, A182).
 *
 * Four tutors, drawn by the site's author, each with 16 faces in
 * public/assets/faces/computer/tutors/tutor1 to tutor4. The face matches
 * the moment: a smile for something found, a thoughtful look for something
 * missed, a sceptical look at a threat, a laugh for a won game, a kind
 * smile after a lost one.
 *
 * Settings: "tutor.site" (1-4, the site's tutor, 4 by default),
 * "tutor.players_choose" (on: players may pick their own on "Me"), and
 * "tutor.user.<id>" (a player's own pick, 0 = the site's).
 */
final class Tutor
{
    public const array NUMBERS = [1, 2, 3, 4];
    public const int DEFAULT_TUTOR = 4;

    /** The face for each mood: a file in the tutor's folder (A182). */
    public const array FACES = [
        'neutral' => '01-neutral.jpg',
        'found' => '03-medium-smile.jpg',
        'missed' => '15-thoughtful.jpg',
        'threat' => '13-medium-sceptical.jpg',
        'win' => '07-laugh.jpg',
        'loss' => '02-small-smile.jpg',
    ];

    /** A moment's kind (ReviewMoments' verdict) => the tutor's mood. */
    private const array MOOD_OF_VERDICT = [
        'found' => 'found',
        'answered' => 'found',
        'plan' => 'found',
        'turned' => 'found',
        'missed' => 'missed',
        'swing' => 'missed',
        'threat' => 'threat',
        'safety' => 'threat',
    ];

    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    /** The mood for a moment's verdict, "neutral" for anything else. */
    public static function moodOf(string $verdict): string
    {
        return self::MOOD_OF_VERDICT[$verdict] ?? 'neutral';
    }

    /** The address of a face, from the site's root: "/assets/faces/computer/tutors/tutor4/03-medium-smile.jpg". */
    public static function facePath(int $tutor, string $mood): string
    {
        return '/assets/faces/computer/tutors/tutor' . $tutor . '/' . (self::FACES[$mood] ?? self::FACES['neutral']);
    }

    // --- Who presents ---

    /** The site's tutor (1-4). */
    public function siteTutor(): int
    {
        $tutor = $this->settings->getInt('tutor.site', self::DEFAULT_TUTOR);

        return in_array($tutor, self::NUMBERS, true) ? $tutor : self::DEFAULT_TUTOR;
    }

    public function playersMayChoose(): bool
    {
        return $this->settings->getBool('tutor.players_choose', true);
    }

    /** A player's own pick (1-4), or 0 when they use the site's tutor. */
    public function ownPickOf(int $userId): int
    {
        $tutor = $this->settings->getInt('tutor.user.' . $userId);

        return in_array($tutor, self::NUMBERS, true) ? $tutor : 0;
    }

    /** The tutor this player sees. */
    public function tutorFor(int $userId): int
    {
        $own = $this->playersMayChoose() ? $this->ownPickOf($userId) : 0;

        return $own !== 0 ? $own : $this->siteTutor();
    }

    // --- Saving ---

    public function saveSiteChoice(int $tutor, bool $playersChoose): void
    {
        $this->settings->set('tutor.site', in_array($tutor, self::NUMBERS, true) ? $tutor : self::DEFAULT_TUTOR);
        $this->settings->set('tutor.players_choose', $playersChoose);
    }

    /** A player's pick; 0 goes back to the site's tutor. */
    public function saveOwnPick(int $userId, int $tutor): void
    {
        $this->settings->set('tutor.user.' . $userId, in_array($tutor, self::NUMBERS, true) ? $tutor : 0);
    }
}
