<?php

/****************************************************
 * THE LADDER'S WORK THAT NEEDS MORE THAN ONE TABLE *
 ****************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Ladder;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Chess\InvalidPosition;
use PhpChess\Domain\Chess\Position;
use PhpChess\Domain\Chess\Rules;
use PhpChess\Domain\Computer\ComputerPlayer;
use PhpChess\Domain\Play\Game;
use PhpChess\Domain\Puzzles\PuzzleSet;
use PhpChess\Domain\Study\StudyScanner;
use PhpChess\Infra\Ladder\LadderRepository;
use PhpChess\Infra\Study\StudyBoardRepository;

/**
 * The ladder's work that needs more than one table:
 *
 *   1. fillIfEmpty()      the first fill: every chapter's puzzles from the
 *                         bundled set, and the sample lessons of chapter 1;
 *   2. repick()           an admin picks a chapter's puzzles again;
 *   3. importLesson()     an admin puts a PGN lesson into a slot (or the
 *                         piece trainer, setTrainerLesson());
 *   4. finalOpponent()    the computer player for a chapter's final game;
 *   5. finalResultFor()   how a finished final game went for the player.
 *
 * Used by LadderAdminController, LadderController, GameController and
 * Services.
 */
final class LadderBook
{
    /** The lesson boards' owner: none, they belong to the site. */
    public const int SITE_OWNER = 0;

    public function __construct(
        private readonly LadderRepository $ladder, // the Ladder's progress and lessons
        private readonly StudyBoardRepository $boards, // study boards and their moves (study_boards and study_moves tables)
        private readonly PuzzleSet $puzzleSet, // the puzzles that come with phpChess
        private readonly StudyScanner $scanner, // checks study content
        private readonly string $sampleLessonsFile = __DIR__ . '/sample-lessons.pgn',
    ) {
    }

    /******************************
     * LADDER BOOK: FILL IF EMPTY *
     ******************************/

    /**
     * Fills every chapter that has no puzzles yet, and adds the sample
     * lessons once. Cheap when there is nothing to do (one small query).
     */
    public function fillIfEmpty(): void
    {
        // Chapters 1-5 have no bundled puzzles, so they are never "missing".
        $counts = $this->ladder->puzzleCounts();
        for ($chapter = Ladder::LAST_CHAPTER_WITHOUT_PUZZLES + 1; $chapter <= Ladder::CHAPTERS; $chapter++) {
            if (!isset($counts[$chapter])) {
                $this->repick($chapter);
            }
        }
        if (!$this->ladder->hasAnyLesson()) {
            $this->addSampleLessons();
        }
    }

    /***********************
     * LADDER BOOK: REPICK *
     ***********************/

    /** Replaces a chapter's puzzles by a fresh pick from the bundled set. */
    public function repick(int $chapter): void
    {
        $puzzles = [];
        foreach (Ladder::pickPuzzles($chapter, $this->puzzleSet->all()) as $puzzle) {
            $puzzles[] = [
                'fen' => $puzzle['fen'],
                'moves' => $puzzle['moves'],
                'rating' => $puzzle['rating'],
                'themes' => $puzzle['themes'],
                'source' => 'lichess:' . $puzzle['id'],
            ];
        }
        $this->ladder->replacePuzzles($chapter, $puzzles);
    }

    /*********************************
     * LADDER BOOK: CHECK OWN PUZZLE *
     *********************************/

    /**
     * An admin's own puzzle, checked with our rules: the FEN must be
     * a position and every move legal in turn. The first move is the
     * opponent's, as in the Lichess database, so at least two are needed.
     *
     * @return array{fen: string, moves: list<string>, rating: int, themes: list<string>, source: string} (PHPStan strict code check)
     * @throws ActionRefused when the position or a move is wrong
     */
    public static function checkOwnPuzzle(string $fen, string $movesText, int $rating): array
    {
        $moves = preg_split('/\s+/', trim($movesText), -1, PREG_SPLIT_NO_EMPTY);
        if ($moves === false || count($moves) < 2 || count($moves) > 30) {
            throw new ActionRefused('ladder.admin.bad_puzzle');
        }
        try {
            $position = Position::fromFen(trim($fen));
        } catch (InvalidPosition) {
            throw new ActionRefused('ladder.admin.bad_puzzle');
        }
        foreach ($moves as $uci) {
            $move = Rules::legalMoveFromUci($position, $uci);
            if ($move === null) {
                throw new ActionRefused('ladder.admin.bad_puzzle');
            }
            $position = $position->play($move);
        }

        return ['fen' => trim($fen), 'moves' => $moves, 'rating' => max(0, min(3000, $rating)), 'themes' => [], 'source' => 'admin'];
    }

    /******************************
     * LADDER BOOK: IMPORT LESSON *
     ******************************/

    /**
     * Imports one lesson from PGN into a chapter's slot; the first game of
     * the text is used. Returns the new board's id.
     *
     * @throws ActionRefused when the PGN can't be read or holds a blocked word
     */
    public function importLesson(int $chapter, int $slot, string $pgnText): int
    {
        if (!Ladder::isChapter($chapter) || $slot < 1 || $slot > Ladder::LESSONS_PER_CHAPTER) {
            throw new ActionRefused('ladder.admin.bad_slot');
        }
        $scan = $this->scanner->scan($pgnText);
        if ($scan['accepted'] === []) {
            throw new ActionRefused('ladder.admin.bad_pgn');
        }
        $lesson = $scan['accepted'][0];
        $boardId = $this->boards->create(
            self::SITE_OWNER, self::titleOf($lesson['tags'], $chapter, $slot), 'ladder', 'pgn', 0, $lesson['tree'], $lesson['result'], $lesson['tags'],
        );
        $this->removeLesson($chapter, $slot);
        $this->ladder->setLesson($chapter, $slot, $boardId);

        return $boardId;
    }

    /***********************************
     * LADDER BOOK: SET TRAINER LESSON *
     ***********************************/

    /**
     * Puts the piece trainer for a piece into a chapter's slot.
     *
     * @throws ActionRefused for an unknown slot or piece
     */
    public function setTrainerLesson(int $chapter, int $slot, string $piece): void
    {
        if (!Ladder::isChapter($chapter) || $slot < 1 || $slot > Ladder::LESSONS_PER_CHAPTER || !PieceTrainer::isPiece($piece)) {
            throw new ActionRefused('ladder.admin.bad_slot');
        }
        $this->removeLesson($chapter, $slot);
        $this->ladder->setLesson($chapter, $slot, 0, $piece);
    }

    /******************************
     * LADDER BOOK: REMOVE LESSON *
     ******************************/

    /** Takes a lesson out of its slot; a study board goes too. */
    public function removeLesson(int $chapter, int $slot): void
    {
        $boardId = $this->ladder->lessons($chapter)[$slot]['board_id'] ?? 0;
        $this->ladder->removeLesson($chapter, $slot);
        if ($boardId > 0) {
            $this->boards->remove($boardId);
        }
    }

    /*****************************************
     * LADDER BOOK: HELPERS OF REMOVE LESSON *
     *****************************************/

    /**
     * The sample lessons, the structure's proof until the full lessons exist:
     * a piece trainer per piece in chapters 1-5, the STOP lessons
     * (sample-lessons.pgn) in chapter 6.
     */
    private function addSampleLessons(): void
    {
        foreach (PieceTrainer::SAMPLES as $chapter => $pieces) {
            foreach ($pieces as $index => $piece) {
                $this->ladder->setLesson($chapter, $index + 1, 0, $piece);
            }
        }

        $text = is_file($this->sampleLessonsFile) ? (string) file_get_contents($this->sampleLessonsFile) : '';
        $slot = 0;
        foreach ($this->scanner->scan($text)['accepted'] as $lesson) {
            $slot++;
            $boardId = $this->boards->create(
                self::SITE_OWNER, self::titleOf($lesson['tags'], 6, $slot), 'ladder', 'pgn', 0, $lesson['tree'], $lesson['result'], $lesson['tags'],
            );
            $this->ladder->setLesson(6, $slot, $boardId);
        }
    }

    /*******************************
     * LADDER BOOK: FINAL OPPONENT *
     *******************************/

    /**
     * The computer player whose rating is closest to the chapter's final
     * opponent rating (the chapter's top + 100), or null when there is none.
     *
     * @param list<ComputerPlayer> $players (PHPStan strict code check)
     */
    public static function finalOpponent(int $chapter, array $players): ?ComputerPlayer
    {
        $target = Ladder::finalOpponentRating($chapter);
        $best = null;
        foreach ($players as $player) {
            if ($best === null || abs($player->elo - $target) < abs($best->elo - $target)) {
                $best = $player;
            }
        }

        return $best;
    }

    /*******************************
     * LADDER BOOK: CHAPTER PLAYER *
     *******************************/

    /**
     * The computer player of a chapter's strength: the one nearest
     * the chapter's middle rating. The tutor plays like it when behind.
     *
     * @param list<ComputerPlayer> $players (PHPStan strict code check)
     */
    public static function chapterPlayer(int $chapter, array $players): ?ComputerPlayer
    {
        $middle = Ladder::topOf($chapter) - intdiv(Ladder::POINTS_PER_CHAPTER, 2);
        $best = null;
        foreach ($players as $player) {
            if ($best === null || abs($player->elo - $middle) < abs($best->elo - $middle)) {
                $best = $player;
            }
        }

        return $best;
    }

    /*****************************
     * LADDER BOOK: TUTOR PLAYER *
     *****************************/

    /**
     * The computer account the tutor plays from: the strongest
     * computer player. Its engine settings are not used: the tutor chooses
     * its own moves (public/assets/js/engine/tutor-chooser.js).
     *
     * @param list<ComputerPlayer> $players (PHPStan strict code check)
     */
    public static function tutorPlayer(array $players): ?ComputerPlayer
    {
        $best = null;
        foreach ($players as $player) {
            if ($best === null || $player->elo > $best->elo) {
                $best = $player;
            }
        }

        return $best;
    }

    /*********************************
     * LADDER BOOK: FINAL RESULT FOR *
     *********************************/

    /**
     * How a finished game went for this player: WON, DRAWN or LOST;
     * '' while it runs, and for an aborted game (it doesn't count).
     */
    public static function finalResultFor(Game $game, int $userId): string
    {
        $playerIsWhite = $game->whiteId === $userId;

        return match ($game->result) {
            Game::RESULT_DRAW => ChapterProgress::DRAWN,
            Game::RESULT_WHITE_WON => $playerIsWhite ? ChapterProgress::WON : ChapterProgress::LOST,
            Game::RESULT_BLACK_WON => $playerIsWhite ? ChapterProgress::LOST : ChapterProgress::WON,
            default => '',
        };
    }

    /************************
     * LADDER BOOK: HELPERS *
     ************************/

    /** @param array<string, string> $tags (PHPStan strict code check) */
    private static function titleOf(array $tags, int $chapter, int $slot): string
    {
        foreach (['Lesson', 'Event'] as $tag) {
            $value = $tags[$tag] ?? '';
            if ($value !== '' && $value !== '?') {
                return $value;
            }
        }

        return 'Chapter ' . $chapter . ', lesson ' . $slot;
    }
}
