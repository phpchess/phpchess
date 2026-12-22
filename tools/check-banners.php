<?php

/*****************************************
 * BANNER CHECK AND BANNER INDEX BUILDER *
 *****************************************/

declare(strict_types=1);

/**
 * Run by hand and by CI, from the project root:
 *
 *   php tools/check-banners.php          checks, and fails when the index is out of date
 *   php tools/check-banners.php --write  checks, and writes a fresh index
 *
 * A banner is a box of asterisks with a title in capitals, as at the top of
 * this file. This script finds every banner in our own code and:
 * - fails when two banners anywhere share a title, so a search for a title
 *   lands in exactly one place;
 * - in the folders listed in rewritten-areas.php, fails when a file has no
 *   banner at the top, a public function has no banner, a banner title
 *   does not start with the file's subject ("CHALLENGES: ..."), or a line
 *   is indented with tabs;
 * - writes the banner index: every banner with its file, the comment
 *   under it and the tables its code reaches. The index is never edited by
 *   hand; a plain run fails when it no longer matches the code.
 *
 * Tables are found two ways: a repository names its table in the SQL as
 * $this->table('games'), and every other class names the table behind
 * each constructor dependency in that dependency's comment
 * ("// the challenges table", "// starts and runs games (games table)").
 */

/**************************
 * BANNER CHECK: SETTINGS *
 **************************/

$foldersToScan = ['src', 'templates', 'public', 'migrations', 'tools'];
$fileTypesToScan = ['php', 'js', 'mjs'];
$foldersToSkip = ['public/assets/vendor'];   // third-party code keeps its own comments
$indexFile = 'docs/BANNER_INDEX.md';

/** @var list<string> $rewrittenFolders (PHPStan strict code check) */
$rewrittenFolders = require __DIR__ . '/rewritten-areas.php';

/*******************************
 * BANNER CHECK: FINDING FILES *
 *******************************/

/**
 * Every file of the given types below a folder, with forward slashes,
 * sorted, leaving out the skipped folders.
 *
 * @param list<string> $fileTypes (PHPStan strict code check)
 * @param list<string> $foldersToSkip (PHPStan strict code check)
 * @return list<string> (PHPStan strict code check)
 */
function findFiles(string $folder, array $fileTypes, array $foldersToSkip): array
{
    if (!is_dir($folder)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || !in_array($file->getExtension(), $fileTypes, true)) {
            continue;
        }
        $path = str_replace('\\', '/', $file->getPathname());
        if (!isInFolders($path, $foldersToSkip)) {
            $files[] = $path;
        }
    }
    sort($files);

    return $files;
}

/*******************************
 * BANNER CHECK: IS IN FOLDERS *
 *******************************/

/**
 * True when the path is one of the entries, or lies in one of the folders.
 *
 * @param list<string> $folders (PHPStan strict code check)
 */
function isInFolders(string $path, array $folders): bool
{
    foreach ($folders as $folder) {
        if ($path === $folder || str_starts_with($path, rtrim($folder, '/') . '/')) {
            return true;
        }
    }

    return false;
}

/*********************************
 * BANNER CHECK: READING BANNERS *
 *********************************/

/**
 * The banners in a text, in order, each as its title and the line it starts on.
 * A banner is a line of only "/" and asterisks, then lines " * TITLE *",
 * then a line of only asterisks and "/".
 *
 * @return list<array{title: string, line: int}> (PHPStan strict code check)
 */
function findBanners(string $text): array
{
    $lines = preg_split('/\R/', $text) ?: [];
    $banners = [];

    for ($index = 0; $index < count($lines); $index++) {
        if (preg_match('#^\s*/\*{3,}\s*$#', $lines[$index]) !== 1) {
            continue;
        }

        // Collect the title lines up to the closing line of asterisks.
        $titleParts = [];
        $next = $index + 1;
        while ($next < count($lines) && preg_match('#^\s*\*\s+(.*?)\s*\*\s*$#', $lines[$next], $match) === 1) {
            $titleParts[] = $match[1];
            $next++;
        }
        $closesBox = $next < count($lines) && preg_match('#^\s*\*{3,}/\s*$#', $lines[$next]) === 1;

        if ($closesBox && $titleParts !== []) {
            $banners[] = ['title' => implode(' ', $titleParts), 'line' => $index + 1];
            $index = $next;
        }
    }

    return $banners;
}

/****************************
 * BANNER CHECK: SUBJECT OF *
 ****************************/

/**
 * The part of a title before the colon: "CHALLENGES" for
 * "CHALLENGES: ACCEPT A CHALLENGE", or null when there is no colon.
 */
function subjectOf(string $title): ?string
{
    $colon = strpos($title, ':');

    return $colon === false ? null : trim(substr($title, 0, $colon));
}

/**********************************
 * BANNER CHECK: READING PHP CODE *
 **********************************/

/**
 * The functions declared in a PHP file, each with its name, whether it is
 * public, the line it starts on, the plain sentences of its doc comment,
 * the class properties it uses ($this->games), the tables it names
 * ($this->table('games')) and the functions of its own class it calls.
 *
 * @return list<array{name: string, isPublic: bool, line: int, comment: list<string>, properties: list<string>, tables: list<string>, calls: list<string>}> (PHPStan strict code check)
 */
function findPhpFunctions(string $code): array
{
    $tokens = token_get_all($code);
    $functions = [];

    foreach ($tokens as $position => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION) {
            continue;
        }
        // A closure ("function (") has no name, and "use function" is an import.
        $namePosition = nextCodeToken($tokens, $position);
        $nameToken = $namePosition === null ? null : $tokens[$namePosition];
        if (!is_array($nameToken) || preg_match('/^[A-Za-z_]\w*$/', $nameToken[1]) !== 1 || isAfterUse($tokens, $position)) {
            continue;
        }

        // Look back over the modifiers (public, static, final ...) to the doc comment.
        $isPublic = true;
        $comment = [];
        for ($back = $position - 1; $back >= 0; $back--) {
            $before = $tokens[$back];
            if (!is_array($before)) {
                break;
            }
            if ($before[0] === T_PRIVATE || $before[0] === T_PROTECTED) {
                $isPublic = false;
            } elseif ($before[0] === T_DOC_COMMENT) {
                $comment = plainSentences($before[1]);
                break;
            } elseif (!in_array($before[0], [T_PUBLIC, T_STATIC, T_FINAL, T_ABSTRACT, T_WHITESPACE], true)) {
                break;
            }
        }

        $body = functionBody($tokens, (int) $namePosition);
        $functions[] = [
            'name' => $nameToken[1],
            'isPublic' => $isPublic,
            'line' => $token[2],
            'comment' => $comment,
            'properties' => matchesIn('/\$this->(\w+)\s*->/', $body),
            'tables' => matchesIn('/->table\(\s*\'(\w+)\'\s*\)/', $body),
            'calls' => matchesIn('/(?:\$this->|self::|static::)(\w+)\s*\(/', $body),
        ];
    }

    return $functions;
}

/*********************************
 * BANNER CHECK: NEXT CODE TOKEN *
 *********************************/

/**
 * The position of the next token that is not white space or a comment.
 *
 * @param array<int, array{int, string, int}|string> $tokens (PHPStan strict code check)
 */
function nextCodeToken(array $tokens, int $position): ?int
{
    for ($next = $position + 1; $next < count($tokens); $next++) {
        $token = $tokens[$next];
        if (!is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            return $next;
        }
    }

    return null;
}

/******************************
 * BANNER CHECK: IS AFTER USE *
 ******************************/

/**
 * True when the code token before this position is "use".
 *
 * @param array<int, array{int, string, int}|string> $tokens (PHPStan strict code check)
 */
function isAfterUse(array $tokens, int $position): bool
{
    for ($back = $position - 1; $back >= 0; $back--) {
        $token = $tokens[$back];
        if (is_array($token) && $token[0] === T_WHITESPACE) {
            continue;
        }

        return is_array($token) && $token[0] === T_USE;
    }

    return false;
}

/*******************************
 * BANNER CHECK: FUNCTION BODY *
 *******************************/

/**
 * The source text of a function from its name to its closing brace,
 * or to its ";" when it has no body.
 *
 * @param array<int, array{int, string, int}|string> $tokens (PHPStan strict code check)
 */
function functionBody(array $tokens, int $namePosition): string
{
    $text = '';
    $depth = 0;
    for ($position = $namePosition; $position < count($tokens); $position++) {
        $token = $tokens[$position];
        $piece = is_array($token) ? $token[1] : $token;
        $text .= $piece;

        if ($piece === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $depth++;
        } elseif ($piece === '}') {
            $depth--;
            if ($depth === 0) {
                break;
            }
        } elseif ($piece === ';' && $depth === 0) {
            break;
        }
    }

    return $text;
}

/****************************
 * BANNER CHECK: MATCHES IN *
 ****************************/

/**
 * The first captured group of every match, each once, in order of appearance.
 *
 * @return list<string> (PHPStan strict code check)
 */
function matchesIn(string $pattern, string $text): array
{
    preg_match_all($pattern, $text, $matches);

    return array_values(array_unique($matches[1]));
}

/*********************************
 * BANNER CHECK: PLAIN SENTENCES *
 *********************************/

/**
 * The plain sentences of a doc comment: its lines without the comment
 * marks, the technical tags (lines starting with "@") and empty lines.
 *
 * @return list<string> (PHPStan strict code check)
 */
function plainSentences(string $docComment): array
{
    $sentences = [];
    foreach (preg_split('/\R/', $docComment) ?: [] as $line) {
        $line = trim($line);
        $line = preg_replace('#^/\*\*|\*/$|^\*#', '', $line) ?? '';
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '@')) {
            continue;
        }
        $sentences[] = $line;
    }

    return $sentences;
}

/****************************************
 * BANNER CHECK: TABLES OF DEPENDENCIES *
 ****************************************/

/**
 * The tables behind each constructor dependency, read from the comment at
 * the end of its line: "private readonly Games $games, // starts and runs
 * games (games table)" gives games => [games]. "(games and moves tables)"
 * gives both.
 *
 * @return array<string, list<string>> (PHPStan strict code check)
 */
function tablesOfDependencies(string $code): array
{
    if (preg_match('/function __construct\((.*?)\)\s*\{/s', $code, $constructor) !== 1) {
        return [];
    }
    preg_match_all('/\$(\w+)[^\n\/]*\/\/([^\n]*)/', $constructor[1], $matches, PREG_SET_ORDER);

    $tables = [];
    foreach ($matches as $match) {
        if (preg_match_all('/\b([a-z_]+(?:(?:, | and )[a-z_]+)*) tables?\b/', $match[2], $named) === 0) {
            continue;
        }
        foreach ($named[1] as $list) {
            foreach (preg_split('/, | and /', $list) ?: [] as $table) {
                $tables[$match[1]][] = $table;
            }
        }
    }

    return $tables;
}

/***********************************
 * BANNER CHECK: TABLES REACHED BY *
 ***********************************/

/**
 * The tables one function reaches: those it names itself, those behind
 * the dependencies it uses, and those of the functions of its own class
 * it calls, followed as far as they go.
 *
 * @param array<string, array{properties: list<string>, tables: list<string>, calls: list<string>}> $functionsByName (PHPStan strict code check)
 * @param array<string, list<string>> $dependencyTables (PHPStan strict code check)
 * @return list<string> (PHPStan strict code check)
 */
function tablesReachedBy(string $name, array $functionsByName, array $dependencyTables): array
{
    $tables = [];
    $toVisit = [$name];
    $visited = [];

    while ($toVisit !== []) {
        $current = array_pop($toVisit);
        if (isset($visited[$current]) || !isset($functionsByName[$current])) {
            continue;
        }
        $visited[$current] = true;
        $function = $functionsByName[$current];

        $tables = array_merge($tables, $function['tables']);
        foreach ($function['properties'] as $property) {
            $tables = array_merge($tables, $dependencyTables[$property] ?? []);
        }
        foreach ($function['calls'] as $called) {
            $toVisit[] = $called;
        }
    }

    $tables = array_values(array_unique($tables));
    sort($tables);

    return $tables;
}

/************************************
 * BANNER CHECK: ONE FILE'S ENTRIES *
 ************************************/

/**
 * The index entries of one file, one per banner: its title, line, the
 * comment under it, the functions under it and the tables they reach.
 * For the file banner, the comment is the class comment and the tables
 * are those of the whole file.
 *
 * @param list<array{title: string, line: int}> $banners (PHPStan strict code check)
 * @return list<array{title: string, line: int, comment: list<string>, functions: list<string>, tables: list<string>}> (PHPStan strict code check)
 */
function entriesOfFile(string $path, string $text, array $banners): array
{
    $isPhp = str_ends_with($path, '.php');
    $functions = $isPhp ? findPhpFunctions($text) : [];
    $dependencyTables = $isPhp ? tablesOfDependencies($text) : [];
    $functionsByName = [];
    foreach ($functions as $function) {
        $functionsByName[$function['name']] = $function;
    }

    $entries = [];
    foreach ($banners as $number => $banner) {
        $nextBannerLine = $banners[$number + 1]['line'] ?? PHP_INT_MAX;
        $isFileBanner = $number === 0;

        // The functions between this banner and the next one.
        $names = [];
        $comment = [];
        $tables = [];
        foreach ($functions as $function) {
            $isUnderBanner = $function['line'] > $banner['line'] && $function['line'] < $nextBannerLine;
            if ($isFileBanner || $isUnderBanner) {
                $tables = array_merge($tables, tablesReachedBy($function['name'], $functionsByName, $dependencyTables));
            }
            if ($isUnderBanner && $function['name'] !== '__construct') {
                $names[] = $function['name'];
                $comment = $function['comment'];
            }
        }
        if (count($names) > 1) {
            $comment = [];   // a shared helper banner: the names say it
        }
        if ($isFileBanner) {
            $names = [];
            $comment = $isPhp ? classComment($text) : [];
        }

        $tables = array_values(array_unique($tables));
        sort($tables);
        $entries[] = ['title' => $banner['title'], 'line' => $banner['line'], 'comment' => $comment, 'functions' => $names, 'tables' => $tables];
    }

    return $entries;
}

/*******************************
 * BANNER CHECK: CLASS COMMENT *
 *******************************/

/**
 * The plain sentences of the first doc comment in a PHP file (the class
 * comment under the "use" lines).
 *
 * @return list<string> (PHPStan strict code check)
 */
function classComment(string $code): array
{
    foreach (token_get_all($code) as $token) {
        if (is_array($token) && $token[0] === T_DOC_COMMENT) {
            return plainSentences($token[1]);
        }
    }

    return [];
}

/*************************************
 * BANNER CHECK: RULES FOR REWRITTEN *
 *************************************/

/**
 * The problems in one file of a rewritten folder: no banner at the top,
 * a public function without its own banner, a title without the file's
 * subject, or a line indented with tabs.
 *
 * @param list<array{title: string, line: int}> $banners (PHPStan strict code check)
 * @return list<string> (PHPStan strict code check)
 */
function problemsOfRewrittenFile(string $path, string $text, array $banners): array
{
    $problems = [];
    $firstCodeLine = firstCodeLine($text);
    if ($banners === [] || ($firstCodeLine !== null && $banners[0]['line'] > $firstCodeLine)) {
        $problems[] = "{$path}: no banner at the top of the file";
    }

    // Every banner after the file banner starts with one subject ("CHALLENGES: ...").
    $subjects = [];
    foreach (array_slice($banners, 1) as $banner) {
        $subject = subjectOf($banner['title']);
        if ($subject === null) {
            $problems[] = "{$path}:{$banner['line']}: the title \"{$banner['title']}\" does not start with the file's subject and a colon";
        } else {
            $subjects[$subject] = true;
        }
    }
    if (count($subjects) > 1) {
        $problems[] = "{$path}: the banners use more than one subject: " . implode(', ', array_keys($subjects));
    }

    // Every public function sits right under a banner of its own.
    if (str_ends_with($path, '.php')) {
        $functions = findPhpFunctions($text);
        foreach ($functions as $number => $function) {
            if (!$function['isPublic'] || $function['name'] === '__construct') {
                continue;
            }
            // The banner must come after the previous function (or after the file banner).
            $previousLine = $number > 0 ? $functions[$number - 1]['line'] : ($banners[0]['line'] ?? 0);
            if (!hasBannerBetween($banners, $previousLine, $function['line'])) {
                $problems[] = "{$path}:{$function['line']}: the public function {$function['name']}() has no banner of its own";
            }
        }
    }

    foreach (preg_split('/\R/', $text) ?: [] as $number => $line) {
        if (preg_match('/^ *\t/', $line) === 1) {
            $problems[] = "{$path}:" . ($number + 1) . ': indented with a tab (use spaces)';
        }
    }

    return $problems;
}

/*********************************
 * BANNER CHECK: FIRST CODE LINE *
 *********************************/

/**
 * The line of "declare", "namespace", "use" or the first class or function
 * in a PHP file, or null for other files.
 */
function firstCodeLine(string $text): ?int
{
    if (preg_match('/^(?:declare|namespace|use|final|class|function|abstract|interface|enum|return)\b/m', $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
        return null;
    }

    return substr_count(substr($text, 0, $match[0][1]), "\n") + 1;
}

/************************************
 * BANNER CHECK: HAS BANNER BETWEEN *
 ************************************/

/**
 * True when a banner starts after one line and before another.
 *
 * @param list<array{title: string, line: int}> $banners (PHPStan strict code check)
 */
function hasBannerBetween(array $banners, int $afterLine, int $beforeLine): bool
{
    foreach ($banners as $banner) {
        if ($banner['line'] > $afterLine && $banner['line'] < $beforeLine) {
            return true;
        }
    }

    return false;
}

/***********************************
 * BANNER CHECK: WRITING THE INDEX *
 ***********************************/

/**
 * The text of the banner index, file by file, in folder order.
 *
 * @param array<string, list<array{title: string, line: int, comment: list<string>, functions: list<string>, tables: list<string>}>> $entriesByFile (PHPStan strict code check)
 */
function indexText(array $entriesByFile): string
{
    $out = "# Banner index\n\n";
    $out .= "Generated by `php tools/check-banners.php --write`. Never edit by hand: change the banners in the code and run the tool again.\n\n";
    $out .= "Every banner in our own code, file by file: its title (unique across the repository), the comment under it, the functions it covers and the tables its code reaches.\n";

    foreach ($entriesByFile as $path => $entries) {
        $out .= "\n## {$path}\n";
        foreach ($entries as $entry) {
            $out .= "\n**{$entry['title']}** (line {$entry['line']})";
            if ($entry['functions'] !== []) {
                $out .= ' · `' . implode('()`, `', $entry['functions']) . '()`';
            }
            $out .= "\n";
            foreach ($entry['comment'] as $sentence) {
                $out .= "{$sentence}\n";
            }
            if ($entry['tables'] !== []) {
                $out .= "\nTables: " . implode(', ', $entry['tables']) . "\n";
            }
        }
    }

    return $out;
}

/****************************
 * BANNER CHECK: RUNNING IT *
 ****************************/

$arguments = $_SERVER['argv'] ?? [];
$writeIndex = is_array($arguments) && in_array('--write', $arguments, true);
$problems = [];
$fileOfTitle = [];      // title => "path:line" where it was first seen
$entriesByFile = [];

foreach ($foldersToScan as $folder) {
    foreach (findFiles($folder, $fileTypesToScan, $foldersToSkip) as $path) {
        $text = (string) file_get_contents($path);
        $banners = findBanners($text);

        foreach ($banners as $banner) {
            $place = "{$path}:{$banner['line']}";
            if (isset($fileOfTitle[$banner['title']])) {
                $problems[] = "{$place}: the title \"{$banner['title']}\" is already used at {$fileOfTitle[$banner['title']]}";
            } else {
                $fileOfTitle[$banner['title']] = $place;
            }
        }

        if (isInFolders($path, $rewrittenFolders)) {
            $problems = array_merge($problems, problemsOfRewrittenFile($path, $text, $banners));
        }
        if ($banners !== []) {
            $entriesByFile[$path] = entriesOfFile($path, $text, $banners);
        }
    }
}

$freshIndex = indexText($entriesByFile);
$currentIndex = is_file($indexFile) ? str_replace("\r\n", "\n", (string) file_get_contents($indexFile)) : '';

if ($writeIndex) {
    file_put_contents($indexFile, $freshIndex);
    echo "Wrote {$indexFile}: " . count($fileOfTitle) . " banners in " . count($entriesByFile) . " files.\n";
} elseif ($currentIndex !== $freshIndex) {
    $problems[] = "{$indexFile} does not match the code: run php tools/check-banners.php --write";
}

if ($problems === []) {
    echo "Banner check passed: " . count($fileOfTitle) . " unique banner titles.\n";
    exit(0);
}

echo "Banner check failed:\n";
foreach ($problems as $problem) {
    echo "  - {$problem}\n";
}
exit(1);
