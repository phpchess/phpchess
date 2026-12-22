<?php

/****************************
 * THE LADDER'S FIXED SHAPE *
 ****************************/

declare(strict_types=1);

namespace PhpChess\Domain\Ladder;

use PhpChess\Domain\Chess\Position;

/**
 * The ladder's fixed shape.
 *
 * 20 chapters of 100 rating points, from 0 to 2000. Chapter 1 is 0-100,
 * chapter 7 is 600-700, chapter 20 is 1900-2000. Each chapter has:
 *   - 20 lessons (study boards of kind "ladder"; the content comes later),
 *   - 100 puzzles (ladder_puzzles),
 *   - 10 tutor games (the teaching game),
 *   - 1 final game against a computer player slightly above the chapter.
 *
 * The chapters stay in code; everything an admin may change
 * (puzzles, lessons) is in the database. Nothing here reads the database.
 *
 * Used in many places, among them ChapterProgress, LadderBook and LadderMap.
 */
final class Ladder
{
    /*********************
     * LADDER: THE SHAPE *
     *********************/

    public const int CHAPTERS = 20;
    public const int POINTS_PER_CHAPTER = 100;
    public const int LESSONS_PER_CHAPTER = 20;
    public const int PUZZLES_PER_CHAPTER = 100;
    public const int TUTOR_GAMES_PER_CHAPTER = 10;

    /**********************************
     * LADDER: OPENING THE FINAL GAME *
     **********************************/

    public const int LESSONS_FOR_FINAL = 15;
    public const int PUZZLES_FOR_FINAL = 70;
    public const int TUTOR_GAMES_FOR_FINAL = 5;

    /*********************************
     * LADDER: TUTOR GAMES ARE BUILT *
     *********************************/

    /**
     * Tutor games are built: they are asked for
     * before the final game, and their dots open a game.
     */
    public static function tutorGamesAreBuilt(): bool
    {
        return true;
    }

    /** The final game's opponent plays this much above the chapter's top. */
    public const int FINAL_OPPONENT_ABOVE = 100;

    /** The final game's time: 5 minutes and 3 seconds a move, played live. */
    public const string FINAL_TIME_CONTROL = '5+3';

    /**
     * Chapters 1-6 (0-600): the final game starts from kings and pawns only,
     * White a few pawns up, and the learner plays White.
     */
    public const string FIRST_FINAL_FEN = '4k3/pp6/8/8/8/8/PPP2PPP/4K3 w - - 0 1';

    /***************************
     * LADDER: FINAL START FEN *
     ***************************/

    /** The final game's start position for a chapter. */
    public static function finalStartFen(int $chapter): string
    {
        return $chapter <= self::MATE_IN_ONE_CHAPTER ? self::FIRST_FINAL_FEN : Position::START_FEN;
    }

    /************************
     * LADDER: FINAL COLOUR *
     ************************/

    /** The learner's colour in the final game: White in chapters 1-6, else decided by the time ("random"). */
    public static function finalColour(int $chapter): string
    {
        return $chapter <= self::MATE_IN_ONE_CHAPTER ? 'w' : 'random';
    }

    /***********************
     * LADDER: TUTOR GAMES *
     ***********************/

    /** Up to this chapter the tutor nudges first and lets the early games be won. */
    public const int GENTLE_CHAPTERS = 10;

    /** In the gentle chapters, games 1-3 make sure the student keeps a lead. */
    public const int SAFE_TUTOR_GAMES = 3;

    /**
     * Chapters 1-6 start from kings and pawns plus the chapter's piece,
     * the student White. Chapter 6 (STOP) gets every piece but the queen.
     */
    public const array TUTOR_START_FENS = [
        1 => '4k3/pppp1ppp/8/8/8/8/PPPP1PPP/4K3 w - - 0 1',
        2 => '2b1k3/pppp1ppp/8/8/8/8/PPPP1PPP/2B1K3 w - - 0 1',
        3 => '1n2k3/pppp1ppp/8/8/8/8/PPPP1PPP/1N2K3 w - - 0 1',
        4 => 'r3k3/pppp1ppp/8/8/8/8/PPPP1PPP/R3K3 w - - 0 1',
        5 => '3qk3/pppp1ppp/8/8/8/8/PPPP1PPP/3QK3 w - - 0 1',
        6 => 'rnb1kbnr/pppppppp/8/8/8/8/PPPPPPPP/RNB1KBNR w KQkq - 0 1',
    ];

    /***************************
     * LADDER: TUTOR START FEN *
     ***************************/

    /** A tutor game's start position: a small one in chapters 1-6, else the normal start. */
    public static function tutorStartFen(int $chapter): string
    {
        return self::TUTOR_START_FENS[$chapter] ?? Position::START_FEN;
    }

    /************************
     * LADDER: TUTOR COLOUR *
     ************************/

    /** The student's colour in tutor game $slot: White in chapters 1-6, then White and Black in turn. */
    public static function tutorColour(int $chapter, int $slot): string
    {
        if (isset(self::TUTOR_START_FENS[$chapter])) {
            return Position::WHITE;
        }

        return $slot % 2 === 1 ? Position::WHITE : Position::BLACK;
    }

    /************************
     * LADDER: TUTOR THEMES *
     ************************/

    /**
     * The patterns the tutor's deliberate moves offer, as the
     * detectors name them (public/assets/js/review/detectors.js):
     * chapters 1-5 take loose pieces, chapter 6 adds mate, from chapter 7
     * on everything the detectors know.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public static function tutorThemes(int $chapter): array
    {
        return match (true) {
            $chapter <= self::LAST_CHAPTER_WITHOUT_PUZZLES => ['wins_hanging'],
            $chapter === self::MATE_IN_ONE_CHAPTER => ['wins_hanging', 'mate'],
            default => ['fork', 'pin', 'skewer', 'wins_hanging', 'mate'],
        };
    }

    /******************************
     * LADDER: IS SAFE TUTOR GAME *
     ******************************/

    /** True when the tutor plays gently in this game: nudges, and the student keeps a lead. */
    public static function isSafeTutorGame(int $chapter, int $slot): bool
    {
        return $chapter <= self::GENTLE_CHAPTERS && $slot <= self::SAFE_TUTOR_GAMES;
    }

    /*************************
     * LADDER: CHAPTER LABEL *
     *************************/

    /**
     * A chapter's label in the list beside the map: "0–100" for the first,
     * then its top rating: "200", "300" ... "2000".
     */
    public static function chapterLabel(int $chapter): string
    {
        return $chapter === 1 ? '0–100' : (string) self::topOf($chapter);
    }

    /**
     * What chapters 1-6 teach: the pieces one by one, then STOP.
     * From chapter 7 on, the chapter's puzzle themes say it.
     */
    public const array FIRST_CHAPTER_TOPICS = [
        1 => 'pawn_king',
        2 => 'bishop',
        3 => 'knight',
        4 => 'rook',
        5 => 'queen',
        6 => 'stop',
    ];

    /**********************
     * LADDER: IS CHAPTER *
     **********************/

    /** True when the Ladder has a chapter with this number. */
    public static function isChapter(int $chapter): bool
    {
        return $chapter >= 1 && $chapter <= self::CHAPTERS;
    }

    /*********************
     * LADDER: BOTTOM OF *
     *********************/

    /** The lowest rating of a chapter: chapter 1 => 0, chapter 7 => 600. */
    public static function bottomOf(int $chapter): int
    {
        return ($chapter - 1) * self::POINTS_PER_CHAPTER;
    }

    /******************
     * LADDER: TOP OF *
     ******************/

    /** The highest rating of a chapter: chapter 1 => 100, chapter 20 => 2000. */
    public static function topOf(int $chapter): int
    {
        return $chapter * self::POINTS_PER_CHAPTER;
    }

    /******************************
     * LADDER: CHAPTER FOR RATING *
     ******************************/

    /** The chapter for a rating: 0-99 => 1, 650 => 7, 2000 and above => 20. */
    public static function chapterForRating(int $rating): int
    {
        $chapter = intdiv(max(0, $rating), self::POINTS_PER_CHAPTER) + 1;

        return min(self::CHAPTERS, $chapter);
    }

    /*********************************
     * LADDER: FINAL OPPONENT RATING *
     *********************************/

    /** The rating the final game's computer player should have. */
    public static function finalOpponentRating(int $chapter): int
    {
        return self::topOf($chapter) + self::FINAL_OPPONENT_ABOVE;
    }

    /***************************************************
     * LADDER: PUZZLES: WHICH ONES BELONG TO A CHAPTER *
     ***************************************************/

    /** The last chapter without puzzles: 0-500 is for learning the moves. */
    public const int LAST_CHAPTER_WITHOUT_PUZZLES = 5;

    /** The chapter whose puzzles are mate in 1 only (500-600). */
    public const int MATE_IN_ONE_CHAPTER = 6;

    /*******************************
     * LADDER: HAS BUNDLED PUZZLES *
     *******************************/

    /** True when the bundled set gives this chapter puzzles (an admin may still add own ones to any chapter). */
    public static function hasBundledPuzzles(int $chapter): bool
    {
        return $chapter > self::LAST_CHAPTER_WITHOUT_PUZZLES;
    }

    /***********************
     * LADDER: PUZZLE BAND *
     ***********************/

    /**
     * The rating band the chapter's puzzles come from. Chapter 6 takes the
     * mate-in-1 puzzles up to 1200 (the bundled set has few easy ones).
     *
     * @return array{0: int, 1: int} lowest and highest puzzle rating (PHPStan strict code check)
     */
    public static function puzzleBand(int $chapter): array
    {
        if ($chapter <= self::MATE_IN_ONE_CHAPTER) {
            return [0, 1199];
        }

        return [self::bottomOf($chapter), self::topOf($chapter) - 1];
    }

    /*************************
     * LADDER: PUZZLE THEMES *
     *************************/

    /**
     * The themes a chapter's puzzles prefer, in the STOP spirit: the
     * first chapters stay with simple, visible ideas. An empty list means
     * any theme. Chapter 6 takes mate in 1 and nothing else.
     *
     * @return list<string> (PHPStan strict code check)
     */
    public static function puzzleThemes(int $chapter): array
    {
        return match (true) {
            $chapter <= self::MATE_IN_ONE_CHAPTER => ['mateIn1'],
            $chapter <= 10 => ['fork', 'pin', 'skewer', 'mateIn1', 'mateIn2', 'hangingPiece', 'discoveredAttack', 'backRankMate'],
            default => [],
        };
    }

    /*****************************
     * LADDER: PUZZLES FOR FINAL *
     *****************************/

    /**
     * How many solved puzzles the final game needs: 70, or 70 % of the
     * chapter's puzzles when it has fewer than 100; none without puzzles.
     */
    public static function puzzlesForFinal(int $puzzleCount): int
    {
        return min(self::PUZZLES_FOR_FINAL, (int) ceil($puzzleCount * self::PUZZLES_FOR_FINAL / self::PUZZLES_PER_CHAPTER));
    }

    /*****************************
     * LADDER: LESSONS FOR FINAL *
     *****************************/

    /** How many lessons the final game needs: 15, or all of them while fewer are written. */
    public static function lessonsForFinal(int $lessonCount): int
    {
        return min(self::LESSONS_FOR_FINAL, $lessonCount);
    }

    /************************
     * LADDER: PICK PUZZLES *
     ************************/

    /**
     * Picks a chapter's puzzles from the bundled set:
     *   0. chapters 1-5: none; chapter 6: mate in 1 only, however few;
     *   1. the puzzles in the chapter's band with one of its themes;
     *   2. if fewer than 100: any theme in the band;
     *   3. if still fewer: the chapters just below (down to chapter 7).
     * The order is fixed (by rating, then id), so every player sees the same.
     *
     * @param list<array{id: string, fen: string, moves: list<string>, rating: int, themes: list<string>, game: string}> $allPuzzles (PHPStan strict code check)
     * @return list<array{id: string, fen: string, moves: list<string>, rating: int, themes: list<string>, game: string}> (PHPStan strict code check)
     */
    public static function pickPuzzles(int $chapter, array $allPuzzles): array
    {
        if (!self::hasBundledPuzzles($chapter)) {
            return [];
        }
        [$lowest, $highest] = self::puzzleBand($chapter);
        $themes = self::puzzleThemes($chapter);

        $inBand = array_values(array_filter($allPuzzles, static fn (array $puzzle): bool => $puzzle['rating'] >= $lowest && $puzzle['rating'] <= $highest));
        usort($inBand, static fn (array $a, array $b): int => [$a['rating'], $a['id']] <=> [$b['rating'], $b['id']]);

        // 1. and 2.: the chapter's themes first, then the rest of the band.
        $withTheme = [];
        $without = [];
        foreach ($inBand as $puzzle) {
            if ($themes === [] || array_intersect($themes, $puzzle['themes']) !== []) {
                $withTheme[] = $puzzle;
            } else {
                $without[] = $puzzle;
            }
        }
        if ($chapter === self::MATE_IN_ONE_CHAPTER) {
            return array_slice($withTheme, 0, self::PUZZLES_PER_CHAPTER);
        }
        $picked = array_slice(array_merge($withTheme, $without), 0, self::PUZZLES_PER_CHAPTER);

        // 3. Top up from the bands below.
        for ($below = $chapter - 1; count($picked) < self::PUZZLES_PER_CHAPTER && $below > self::MATE_IN_ONE_CHAPTER; $below--) {
            $pickedIds = array_column($picked, 'id');
            foreach (self::pickPuzzles($below, $allPuzzles) as $puzzle) {
                if (count($picked) >= self::PUZZLES_PER_CHAPTER) {
                    break;
                }
                if (!in_array($puzzle['id'], $pickedIds, true)) {
                    $picked[] = $puzzle;
                }
            }
        }

        return $picked;
    }

    /************************
     * LADDER: HIGHEST OPEN *
     ************************/

    /**
     * The highest chapter a player may open: their starting chapter, or the
     * one after the highest chapter they passed, whichever is higher. Every
     * chapter below it stays open.
     *
     * @param array<int, ChapterProgress> $progress chapter => progress (PHPStan strict code check)
     */
    public static function highestOpen(int $startChapter, array $progress): int
    {
        $highest = $startChapter;
        foreach ($progress as $chapter => $chapterProgress) {
            if ($chapterProgress->isPassed()) {
                $highest = max($highest, $chapter + 1);
            }
        }

        return min(self::CHAPTERS, $highest);
    }

    /*************************
     * LADDER: START CHAPTER *
     *************************/

    /**
     * The chapter a player starts at: from their rating once it says
     * something (a rated game played, or a start value set by the strength
     * test), otherwise chapter 1.
     *
     * @param array{rating: int, games_played: int}|null $ratingRow (PHPStan strict code check)
     */
    public static function startChapter(?array $ratingRow, int $defaultStartRating): int
    {
        if ($ratingRow === null) {
            return 1;
        }
        $saysSomething = $ratingRow['games_played'] > 0 || $ratingRow['rating'] !== $defaultStartRating;

        return $saysSomething ? self::chapterForRating($ratingRow['rating']) : 1;
    }
}
