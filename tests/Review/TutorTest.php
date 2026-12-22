<?php

/************************************
 * THE REVIEW'S TUTOR AND LAST WORD *
 ************************************/

declare(strict_types=1);

namespace PhpChess\Tests\Review;

use PhpChess\Domain\Review\Commentary;
use PhpChess\Domain\Review\GameLine;
use PhpChess\Domain\Review\Tutor;
use PhpChess\Infra\Migration\MigrationRunner;
use PhpChess\Infra\System\SettingsRepository;
use PhpChess\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The review's tutor and last word: the face matches
 * the moment, the admin's and the player's choice of tutor, and the warm
 * text after a mate, the same for the same game every time.
 */
final class TutorTest extends TestCase
{
    public function testTheFaceMatchesTheMoment(): void
    {
        self::assertSame('found', Tutor::moodOf('found'));
        self::assertSame('missed', Tutor::moodOf('swing'));
        self::assertSame('threat', Tutor::moodOf('safety'));
        self::assertSame('neutral', Tutor::moodOf('anything else'));
        self::assertSame('/assets/faces/computer/tutors/tutor4/07-laugh.jpg', Tutor::facePath(4, 'win'));
        foreach (Tutor::FACES as $file) {
            self::assertFileExists(dirname(__DIR__, 2) . '/public/assets/faces/computer/tutors/tutor1/' . $file);
        }
    }

    public function testAMateGetsAWarmLastWordForTheWinnerAndTheLoser(): void
    {
        // Fool's mate: Black mates on the 4th ply.
        $line = new GameLine('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1', ['f2f3', 'e7e5', 'g2g4', 'd8h4']);

        self::assertSame('review.mate_win.3', Commentary::closingKeyFor($line, 'b', 7));
        self::assertSame('review.mate_loss.3', Commentary::closingKeyFor($line, 'w', 7));
        self::assertSame(Commentary::closingKeyFor($line, 'b', 7), Commentary::closingKeyFor($line, 'b', 7), 'Fixed per game.');

        $noMate = new GameLine('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1', ['e2e4', 'e7e5']);
        self::assertSame('', Commentary::closingKeyFor($noMate, 'w', 7));
    }

    public function testTheAdminAndThePlayerChooseTheTutor(): void
    {
        $database = TestDatabase::connectEmpty($this);
        try {
            (new MigrationRunner($database, MigrationRunner::loadFolder(dirname(__DIR__, 2) . '/migrations')))->runPending();
            $tutor = new Tutor(new SettingsRepository($database));

            self::assertSame(4, $tutor->tutorFor(5), 'Tutor 4 by default.');
            $tutor->saveOwnPick(5, 2);
            self::assertSame(2, $tutor->tutorFor(5));
            $tutor->saveSiteChoice(1, false);
            self::assertSame(1, $tutor->tutorFor(5), 'When players may not choose, the site\'s tutor shows.');
            $tutor->saveSiteChoice(9, true);
            self::assertSame(4, $tutor->siteTutor(), 'A tutor that does not exist falls back to the default.');
        } finally {
            TestDatabase::dropTestTables($database);
        }
    }
}
