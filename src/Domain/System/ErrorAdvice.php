<?php

/********************************************************
 * WHAT THE ADMIN CAN DO ABOUT AN ERROR, IN PLAIN WORDS *
 ********************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\System;

/**
 * What the admin can do about an error, in plain words.
 *
 * Each rule below looks for words in the error's kind and message. The
 * first rule that matches names the advice text in lang/en.php
 * ("errors.advice.<name>"). An error no rule knows gets the general advice:
 * check whether the site works, and report it as a bug if it keeps coming.
 *
 * To add advice: add a line to RULES and the text to lang/en.php.
 *
 * Used by AdminInboxController.
 */
final class ErrorAdvice
{
    /** Advice name => words to look for (any of them, case does not matter). */
    private const array RULES = [
        'database_down' => ['SQLSTATE[HY000] [2002]', 'SQLSTATE[HY000] [1045]', 'server has gone away', 'Connection refused', 'Too many connections'],
        'updates_missing' => ['SQLSTATE[42S02]', 'SQLSTATE[42S22]', "doesn't exist", 'Unknown column'],
        'folder_rights' => ['Permission denied', 'failed to open stream', 'Failed to open stream', 'is not writable', 'Read-only file system'],
        'disk_full' => ['No space left', 'Disk quota exceeded', 'disk full'],
        'memory' => ['Allowed memory size'],
        'time_limit' => ['Maximum execution time'],
        'mail' => ['MailFailed', 'SMTP', 'mail()'],
        'network' => ['Could not resolve host', 'cURL error', 'curl_', 'Connection timed out', 'SSL certificate'],
        'csrf_or_session' => ['session_start', 'headers already sent'],
    ];

    /**************************
     * ERROR ADVICE: NAME FOR *
     **************************/

    /** The advice name for one error, for example "folder_rights", or "unknown". */
    public static function nameFor(string $kind, string $message): string
    {
        $text = $kind . ' ' . $message;
        foreach (self::RULES as $name => $words) {
            foreach ($words as $word) {
                if (stripos($text, $word) !== false) {
                    return $name;
                }
            }
        }

        return 'unknown';
    }

    /**********************************
     * ERROR ADVICE: LANGUAGE KEY FOR *
     **********************************/

    /** The language key of the advice for one error. */
    public static function languageKeyFor(string $kind, string $message): string
    {
        return 'errors.advice.' . self::nameFor($kind, $message);
    }
}
