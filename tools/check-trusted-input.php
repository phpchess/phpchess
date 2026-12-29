<?php

/***********************
 * TRUSTED INPUT CHECK *
 ***********************/

/**
 * Trusted input check.
 *
 * Everything a visitor's browser sends can be forged: the address line,
 * form fields, cookies and every header, the Host header included. So
 * phpChess reads the request in one place only, and never builds a link
 * that leaves the page (email, push, invitation, PGN, calendar) from it:
 * those links use the site's stored address, SiteAddress.
 *
 * This script fails (exit code 1) when code
 *   - reads $_SERVER, $_GET, $_POST, $_COOKIE, $_FILES, $_REQUEST or $_ENV,
 *     or the raw headers, anywhere but src/Http/Request.php;
 *   - uses the request's own address ($request->baseUrl()) outside the two
 *     places that may store it as the site's address: the installer and the
 *     admin's own visit in the Kernel;
 *   - uses the request's Host ($request->host) outside Request.php;
 *   - reads the Host header or a proxy header (Forwarded, X-Forwarded-...,
 *     X-Real-IP and the like) through $request->header(); phpChess trusts
 *     none of them, so no file is allowed to.
 *
 * Background: docs/proofs/core-10-root-cause.md.
 *
 * Run from the project root:  php tools/check-trusted-input.php
 */

declare(strict_types=1);

/*********************************
 * CHECK TRUSTED INPUT: SETTINGS *
 *********************************/

$foldersToCheck = ['src', 'public', 'templates'];

$separator = DIRECTORY_SEPARATOR;
$requestFile = "src{$separator}Http{$separator}Request.php";

/** The only files that may use the request's own address: they store it as the site's address. */
$baseUrlFiles = [
    "src{$separator}Kernel{$separator}Kernel.php",
    "src{$separator}Install{$separator}InstallerController.php",
];

/** PHP's raw request data; only Request.php reads it. */
$rawRequestData = '/\$_(SERVER|GET|POST|COOKIE|FILES|REQUEST|ENV)\b|\b(getallheaders|apache_request_headers)\s*\(|\bgetenv\s*\(\s*[\'"]HTTP_/';

/** The request's own address, built from the Host header. */
$requestBaseUrl = '/->baseUrl\s*\(/';

/** The request's Host property (a method call such as ->host() is something else). */
$requestHost = '/request->host\b(?!\s*\()/';

/** Headers that only say where the browser thinks it is, or what a proxy claims. */
$untrustedHeaders = '/->header\(\s*[\'"](host|forwarded|x-forwarded-[a-z-]*|x-real-ip|x-client-ip|client-ip|x-original-[a-z-]*|x-rewrite-url|x-host)[\'"]/i';

/***************************************
 * CHECK TRUSTED INPUT: LIST PHP FILES *
 ***************************************/

/**
 * Every PHP file below the folder.
 *
 * @return list<string> (PHPStan strict code check)
 */
function listPhpFilesForInputCheck(string $folder): array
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

/*********************************
 * CHECK TRUSTED INPUT: CHECKING *
 *********************************/

$problems = [];
foreach ($foldersToCheck as $folder) {
    foreach (listPhpFilesForInputCheck($folder) as $path) {
        $isRequestFile = $path === $requestFile;
        $lines = file($path) ?: [];

        foreach ($lines as $index => $line) {
            $lineNumber = $index + 1;

            if (!$isRequestFile && preg_match($rawRequestData, $line) === 1) {
                $problems[] = "{$path}:{$lineNumber}: reads raw request data; use the Request object (K16)";
            }

            if (!in_array($path, $baseUrlFiles, true) && preg_match($requestBaseUrl, $line) === 1) {
                $problems[] = "{$path}:{$lineNumber}: uses the request's own address; links use SiteAddress (K16)";
            }

            if (!$isRequestFile && preg_match($requestHost, $line) === 1) {
                $problems[] = "{$path}:{$lineNumber}: uses the request's Host header; use SiteAddress (K16)";
            }

            if (preg_match($untrustedHeaders, $line) === 1) {
                $problems[] = "{$path}:{$lineNumber}: reads a Host or proxy header, which any visitor can forge (K16)";
            }
        }
    }
}

/*******************************
 * CHECK TRUSTED INPUT: RESULT *
 *******************************/

if ($problems === []) {
    echo "Trusted input check passed: only Request.php reads the request; no link is built from the Host header or a proxy header (K16).\n";
    exit(0);
}

echo "Trusted input check failed:\n";
foreach ($problems as $problem) {
    echo "  - {$problem}\n";
}
exit(1);
