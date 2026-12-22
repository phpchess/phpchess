<?php

/***************************
 * THE ADMIN'S LADDER PAGE *
 ***************************/

declare(strict_types=1);

namespace PhpChess\Http\Web\Admin;

use PhpChess\Domain\ActionRefused;
use PhpChess\Domain\Ladder\Ladder;
use PhpChess\Domain\Ladder\LadderBook;
use PhpChess\Domain\Ladder\PieceTrainer;
use PhpChess\Http\Request;
use PhpChess\Http\Response;
use PhpChess\Http\Web\MemberPages;
use PhpChess\Kernel\Services;

/**
 * The admin's ladder page: one chapter at a time.
 *
 * Addresses (Routes.php), admins only:
 *   GET  /admin/ladder?chapter=N                          the chapter's lessons and puzzles
 *   POST /admin/ladder/{chapter}/repick                    picks the chapter's puzzles again from the bundled set
 *   POST /admin/ladder/{chapter}/puzzles                   adds an own puzzle (FEN and moves)
 *   POST /admin/ladder/{chapter}/puzzles/{n}/remove        removes one puzzle
 *   POST /admin/ladder/{chapter}/lessons/{n}               puts a PGN lesson into slot n
 *   POST /admin/ladder/{chapter}/lessons/{n}/trainer       puts the piece trainer into slot n
 *   POST /admin/ladder/{chapter}/lessons/{n}/remove        empties slot n
 *
 * Every change is written to the audit log.
 *
 * Called by the router.
 */
final class LadderAdminController
{
    public function __construct(
        private readonly Services $services, // every service of the site, built on first use
        private readonly AdminPages $pages, // the logged-in admin, texts and the frame of admin pages
    ) {
    }

    /*********************************
     * LADDER ADMIN CONTROLLER: SHOW *
     *********************************/

    /** Answers GET /admin/ladder. */
    public function show(Request $request): Response
    {
        $this->services->ladderBook()->fillIfEmpty();
        $chapter = (int) $request->queryValue('chapter', '1');
        if (!Ladder::isChapter($chapter)) {
            $chapter = 1;
        }
        $boards = [];
        $trainers = [];
        foreach ($this->services->ladder()->lessons($chapter) as $slot => $lesson) {
            if ($lesson['trainer'] !== '') {
                $trainers[$slot] = $lesson['trainer'];
            } else {
                $boards[$slot] = $this->services->studyBoards()->find($lesson['board_id']);
            }
        }

        return $this->pages->render($request, 'admin/ladder', 'admin.ladder.title', [
            'chapter' => $chapter,
            'puzzles' => $this->services->ladder()->puzzles($chapter),
            'lessons' => $boards,
            'trainers' => $trainers,
            'pieces' => array_keys(PieceTrainer::PIECES),
            'puzzleBand' => Ladder::puzzleBand($chapter),
            'puzzleThemes' => Ladder::puzzleThemes($chapter),
        ]);
    }

    /***********************************
     * LADDER ADMIN CONTROLLER: REPICK *
     ***********************************/

    /**
     * Answers POST /admin/ladder/{chapter}/repick.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function repick(Request $request, array $parts): Response
    {
        $chapter = $this->chapterFrom($parts);
        $this->services->ladderBook()->repick($chapter);
        $this->pages->audit($request, 'ladder.puzzles', 'picked again for chapter ' . $chapter);

        return $this->pages->redirect($request, self::pathOf($chapter), 'success', 'admin.saved');
    }

    /***************************************
     * LADDER ADMIN CONTROLLER: ADD PUZZLE *
     ***************************************/

    /**
     * Answers POST /admin/ladder/{chapter}/puzzles.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function addPuzzle(Request $request, array $parts): Response
    {
        $chapter = $this->chapterFrom($parts);
        try {
            $puzzle = LadderBook::checkOwnPuzzle($request->formValue('fen'), $request->formValue('moves'), (int) $request->formValue('rating', '0'));
        } catch (ActionRefused $refusal) {
            return $this->pages->redirect($request, self::pathOf($chapter), 'error', $refusal->languageKey);
        }
        $this->services->ladder()->addPuzzle($chapter, $puzzle);
        $this->pages->audit($request, 'ladder.puzzles', 'own puzzle added to chapter ' . $chapter);

        return $this->pages->redirect($request, self::pathOf($chapter), 'success', 'admin.saved');
    }

    /******************************************
     * LADDER ADMIN CONTROLLER: REMOVE PUZZLE *
     ******************************************/

    /**
     * Answers POST /admin/ladder/{chapter}/puzzles/{n}/remove.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function removePuzzle(Request $request, array $parts): Response
    {
        $chapter = $this->chapterFrom($parts);
        $position = MemberPages::idFrom($parts, 'n');
        $this->services->ladder()->removePuzzle($chapter, $position);
        $this->pages->audit($request, 'ladder.puzzles', 'puzzle ' . $position . ' removed from chapter ' . $chapter);

        return $this->pages->redirect($request, self::pathOf($chapter), 'success', 'admin.saved');
    }

    /***************************************
     * LADDER ADMIN CONTROLLER: SET LESSON *
     ***************************************/

    /**
     * Answers POST /admin/ladder/{chapter}/lessons/{n}.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function setLesson(Request $request, array $parts): Response
    {
        $chapter = $this->chapterFrom($parts);
        $slot = MemberPages::idFrom($parts, 'n');
        try {
            $this->services->ladderBook()->importLesson($chapter, $slot, $request->formValue('pgn'));
        } catch (ActionRefused $refusal) {
            return $this->pages->redirect($request, self::pathOf($chapter), 'error', $refusal->languageKey);
        }
        $this->pages->audit($request, 'ladder.lessons', 'lesson ' . $slot . ' of chapter ' . $chapter . ' set');

        return $this->pages->redirect($request, self::pathOf($chapter), 'success', 'admin.saved');
    }

    /****************************************
     * LADDER ADMIN CONTROLLER: SET TRAINER *
     ****************************************/

    /**
     * Puts the piece trainer for a piece into slot n.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function setTrainer(Request $request, array $parts): Response
    {
        $chapter = $this->chapterFrom($parts);
        $slot = MemberPages::idFrom($parts, 'n');
        $piece = $request->formValue('piece');
        try {
            $this->services->ladderBook()->setTrainerLesson($chapter, $slot, $piece);
        } catch (ActionRefused $refusal) {
            return $this->pages->redirect($request, self::pathOf($chapter), 'error', $refusal->languageKey);
        }
        $this->pages->audit($request, 'ladder.lessons', 'lesson ' . $slot . ' of chapter ' . $chapter . ' set to the ' . $piece . ' trainer');

        return $this->pages->redirect($request, self::pathOf($chapter), 'success', 'admin.saved');
    }

    /******************************************
     * LADDER ADMIN CONTROLLER: REMOVE LESSON *
     ******************************************/

    /**
     * Answers POST /admin/ladder/{chapter}/lessons/{n}/remove.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    public function removeLesson(Request $request, array $parts): Response
    {
        $chapter = $this->chapterFrom($parts);
        $slot = MemberPages::idFrom($parts, 'n');
        $this->services->ladderBook()->removeLesson($chapter, $slot);
        $this->pages->audit($request, 'ladder.lessons', 'lesson ' . $slot . ' of chapter ' . $chapter . ' removed');

        return $this->pages->redirect($request, self::pathOf($chapter), 'success', 'admin.saved');
    }

    /************************************
     * LADDER ADMIN CONTROLLER: HELPERS *
     ************************************/

    /**
     * The chapter from the address; an unknown one counts as chapter 1.
     *
     * @param array<string, string> $parts (PHPStan strict code check)
     */
    private function chapterFrom(array $parts): int
    {
        $chapter = MemberPages::idFrom($parts, 'chapter');

        return Ladder::isChapter($chapter) ? $chapter : 1;
    }

    private static function pathOf(int $chapter): string
    {
        return '/admin/ladder?chapter=' . $chapter;
    }
}
