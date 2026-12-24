<?php

/****************
 * HEADER CHECK *
 ****************/

/**
 * Header check.
 *
 * Every PHP file in src/, tests/, public/, templates/, migrations/ and tools/ must start with a header comment
 * that says what the file is. This script lists the files that don't, and
 * exits with code 1 if there are any, so CI fails.
 *
 * In the folders listed in rewritten-areas.php the comments must also
 * stand on their own: no feature ids, decision numbers,
 * contract numbers, work ids (chunks, backlog items), "See:"
 * lines or names of documents. This applies to every comment
 * in those files, not only the header.
 *
 * Run from the project root:  php tools/check-headers.php
 */

declare(strict_types=1);

/***************************
 * CHECK HEADERS: SETTINGS *
 ***************************/

$foldersToCheck = ['src', 'tests', 'public', 'templates', 'migrations', 'tools'];

/** @var list<string> $rewrittenFolders (PHPStan strict code check) */
$rewrittenFolders = require __DIR__ . '/rewritten-areas.php';

/**
 * What an outside reference looks like, with the words used in the message.
 * The feature id prefixes are those of the feature list.
 */
$outsideReferences = [
    'a feature id' => '/\b(?:ADM|API|C|CP|G|ID|INS|L|N|R|SCH|T|TU|UI)-\d{2}\b/',
    'a decision number' => '/\bA\d{1,3}\b/',
    'a contract number' => '/\bK\d{1,2}\b/',
    'a work id' => '/\b(?:Admin|Club|Code|Core|Engine|Lang|Lichess|Login|Look|Play|Release|Test|Tour|Tutor)-\d{1,3}\b/',
    'a "See:" line' => '/^\s*(?:\*|\/\/)?\s*See:/m',
    'the name of a document' => '/\b[A-Z_]{3,}\.md\b/',
];

/*********************************
 * CHECK HEADERS: FIND PHP FILES *
 *********************************/

/**
 * Returns every .php file below the given folder.
 *
 * @return list<string> (PHPStan strict code check)
 */
function findPhpFiles(string $folder): array
{
    if (!is_dir($folder)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
    sort($files);

    return $files;
}

/*************************************
 * CHECK HEADERS: HAS HEADER COMMENT *
 *************************************/

/**
 * A file passes when, after the opening "<?php" and an optional
 * "declare(strict_types=1);" and namespace/use lines, the first real content
 * is a doc comment (starting with "/**").
 */
function hasHeaderComment(string $path): bool
{
    $tokens = token_get_all((string) file_get_contents($path));

    foreach ($tokens as $token) {
        if (!is_array($token)) {
            // A plain character such as ";" from declare(...); keep looking.
            continue;
        }

        [$type] = $token;

        if ($type === T_DOC_COMMENT) {
            return true;
        }

        $skippable = [T_OPEN_TAG, T_WHITESPACE, T_DECLARE, T_STRING, T_LNUMBER,
            T_NAMESPACE, T_NAME_QUALIFIED, T_USE, T_AS, T_COMMENT];
        if (!in_array($type, $skippable, true)) {
            // Real code (a class, a function, an echo) came before any header.
            return false;
        }
    }

    return false;
}

/****************************************
 * CHECK HEADERS: OUTSIDE REFERENCES IN *
 ****************************************/

/**
 * The outside references in the comments of one file, as messages with
 * the line number.
 *
 * @param array<string, string> $outsideReferences (PHPStan strict code check)
 * @return list<string> (PHPStan strict code check)
 */
function outsideReferencesIn(string $path, array $outsideReferences): array
{
    $found = [];
    foreach (token_get_all((string) file_get_contents($path)) as $token) {
        if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        foreach ($outsideReferences as $what => $pattern) {
            if (preg_match($pattern, $token[1], $match) === 1) {
                $found[] = "{$path}:{$token[2]}: {$what} in a comment (\"" . trim($match[0]) . '")';
            }
        }
    }

    return $found;
}

/************************************
 * CHECK HEADERS: RUNNING THE CHECK *
 ************************************/

$missing = [];
$references = [];
foreach ($foldersToCheck as $folder) {
    foreach (findPhpFiles($folder) as $path) {
        if (!hasHeaderComment($path)) {
            $missing[] = $path;
        }
        foreach ($rewrittenFolders as $rewrittenFolder) {
            $slashedPath = str_replace('\\', '/', $path);
            if ($slashedPath === $rewrittenFolder || str_starts_with($slashedPath, $rewrittenFolder . '/')) {
                $references = array_merge($references, outsideReferencesIn($path, $outsideReferences));
            }
        }
    }
}

if ($missing === [] && $references === []) {
    echo "Header check passed: every PHP file has a header comment.\n";
    exit(0);
}

if ($missing !== []) {
    echo "These files have no header comment (see ARCHITECTURE.md §11):\n";
    foreach ($missing as $path) {
        echo "  - {$path}\n";
    }
}
if ($references !== []) {
    echo "These comments refer outside the code (ARCHITECTURE.md §11, no outside references):\n";
    foreach ($references as $reference) {
        echo "  - {$reference}\n";
    }
}
exit(1);
