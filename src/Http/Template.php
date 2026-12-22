<?php

/*************************************************
 * RENDERS THE PLAIN PHP TEMPLATES IN TEMPLATES/ *
 *************************************************/

declare(strict_types=1);

namespace PhpChess\Http;

use RuntimeException;

/**
 * Renders the plain PHP templates in templates/ (§11).
 *
 * A template is an ordinary PHP file with HTML. The values passed to render()
 * become variables of the same name inside it ("title" becomes $title), and
 * every value printed goes through e(). Each template lists the
 * variables it expects in its header comment.
 *
 * A file in templates/local/ with the same name wins over the core one, so a
 * server admin can change a page without touching the core files.
 *
 * Used by PageRenderer, InstallerController, Kernel and Services.
 */
final class Template
{
    public function __construct(private readonly string $templateFolder)
    {
    }

    /********************
     * TEMPLATE: RENDER *
     ********************/

    /**
     * Renders one template and returns the HTML.
     *
     * @param string               $name       for example "install/database" (no ".php")
     * @param array<string, mixed> $variables  name => value, available in the template (PHPStan strict code check)
     */
    public function render(string $name, array $variables = []): string
    {
        if (preg_match('#^[a-z0-9_/-]+$#', $name) !== 1) {
            throw new RuntimeException("Not a template name: {$name}");
        }

        $file = $this->templateFolder . '/local/' . $name . '.php';
        if (!is_file($file)) {
            $file = $this->templateFolder . '/' . $name . '.php';
        }
        if (!is_file($file)) {
            throw new RuntimeException("Template not found: {$name}");
        }

        // The template sees the variables by name, plus $template for
        // rendering parts (for example the shared layout).
        $variables['template'] = $this;

        ob_start();
        try {
            self::includeSealed($file, $variables);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    /****************************************************
     * TEMPLATE: RUNNING THE TEMPLATE IN A SEALED SPACE *
     ****************************************************/

    /**
     * Runs one template file inside a function of its own, so the template
     * sees only its variables: none of render()'s own names ($name, $file,
     * ...) can hide a variable that was passed in, and $this is not reachable.
     * The two parameters start with "__", a prefix no template variable uses.
     *
     * @param array<string, mixed> $__variables (PHPStan strict code check)
     */
    private static function includeSealed(string $__file, array $__variables): void
    {
        foreach (array_keys($__variables) as $variableName) {
            if (str_starts_with($variableName, '__')) {
                throw new RuntimeException("A template variable may not start with \"__\": {$variableName}");
            }
        }
        unset($variableName);

        extract($__variables);
        require $__file;
    }
}
