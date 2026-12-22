<?php

/**********************
 * TEMPLATE RENDERING *
 **********************/

declare(strict_types=1);

namespace PhpChess\Tests\Http;

use PhpChess\Domain\Language\Translator;
use PhpChess\Http\Template;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Template rendering: a template sees exactly the variables it was
 * given, even ones named like render()'s own working variables.
 */
final class TemplateTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    // --- The sealed space ---

    public function testAPassedNameReachesThePlayerNamePartial(): void
    {
        $template = new Template(self::ROOT . '/templates');
        $translator = new Translator(self::ROOT . '/lang', 'en');

        $html = $template->render('partials/player_name', ['name' => 'Anna', 't' => $translator]);

        self::assertStringContainsString('Anna', $html);
        self::assertStringNotContainsString('partials/player_name', $html);
    }

    public function testAComputerPlayerShowsTheComputerIcon(): void
    {
        $template = new Template(self::ROOT . '/templates');
        $translator = new Translator(self::ROOT . '/lang', 'en');

        $html = $template->render('partials/player_name', ['name' => 'Bella (computer)', 't' => $translator]);

        self::assertStringContainsString('Bella', $html);
        self::assertStringContainsString('computer-mark', $html);
    }

    public function testAVariableStartingWithTwoUnderscoresIsRefused(): void
    {
        $this->expectException(RuntimeException::class);

        (new Template(self::ROOT . '/templates'))->render('partials/icon', ['icon' => 'play', '__file' => 'x']);
    }
}
