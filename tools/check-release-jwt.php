<?php

/**************************************************************
 * JWT CHECK OF A RELEASE FOLDER, CALLED BY BUILD-RELEASE.PHP *
 **************************************************************/

/**
 * JWT check of a release folder, called by build-release.php.
 *
 * Web Push signs a short ticket (a JWT) to prove who the server is. The JWT
 * library can also make tokens with no signature ("none") and use the obsolete
 * RSA1_5 encryption; phpChess never wants either, so the release build deletes
 * that code. This script proves it on the released files themselves:
 *   1. none of the unsafe classes can be loaded, and
 *   2. web-push still makes its VAPID ticket, signed with ES256.
 * It runs in its own PHP process, so only the release's vendor/ is loaded,
 * never the development copy. Nothing is sent anywhere: the ticket is made
 * and checked in memory. On Windows (XAMPP) OpenSSL needs the variable
 * OPENSSL_CONF set before PHP starts; build-release.php sets it.
 *
 * Run:  php tools/check-release-jwt.php <release folder> <class name> ...
 * Exit code 0 when both proofs hold, 1 otherwise.
 */

declare(strict_types=1);

/*************************************
 * CHECK RELEASE JWT: FAIL JWT CHECK *
 *************************************/

/** Prints the message and stops with an error. */
function failJwtCheck(string $message): never
{
    fwrite(STDERR, "JWT check failed: {$message}\n");
    exit(1);
}

/****************************************
 * CHECK RELEASE JWT: DECODE BASE64 URL *
 ****************************************/

/** Decodes base64url (the JWT alphabet: - and _ instead of + and /, no padding). */
function decodeBase64Url(string $text): string
{
    $decoded = base64_decode(strtr($text, '-_', '+/'), true);

    return $decoded === false ? '' : $decoded;
}

/***************************************
 * CHECK RELEASE JWT: 1. THE ARGUMENTS *
 ***************************************/

$releaseFolder = $argv[1] ?? '';
$unsafeClasses = array_slice($argv, 2);
$autoloadFile = $releaseFolder . '/vendor/autoload.php';
if (!is_file($autoloadFile)) {
    failJwtCheck("no vendor/autoload.php in \"{$releaseFolder}\".");
}
if ($unsafeClasses === []) {
    failJwtCheck('no class names given.');
}

require $autoloadFile;

/***********************************************************
 * CHECK RELEASE JWT: 2. NONE OF THE UNSAFE CLASSES EXISTS *
 ***********************************************************/

// A file that is still there but fails to load (its parent class is missing)
// also fails the check: the file must be gone, not merely broken.
foreach ($unsafeClasses as $className) {
    try {
        $classExists = class_exists($className);
    } catch (Throwable) {
        failJwtCheck("the file of {$className} is still in the release.");
    }
    if ($classExists) {
        failJwtCheck("the class {$className} can still be loaded.");
    }
}

/**************************************************************************
 * CHECK RELEASE JWT: 3. WEB-PUSH STILL SIGNS ITS VAPID TICKET WITH ES256 *
 **************************************************************************/

// A new key pair, read back the way web-push reads its settings (validate()
// turns the stored text keys into the raw bytes getVapidHeaders() needs).
$keys = Minishlink\WebPush\VAPID::createVapidKeys();
$storedPublicKey = $keys['publicKey'] ?? null;
$storedPrivateKey = $keys['privateKey'] ?? null;
if (!is_string($storedPublicKey) || !is_string($storedPrivateKey)) {
    failJwtCheck('web-push made no VAPID key pair.');
}
$vapid = Minishlink\WebPush\VAPID::validate([
    'subject' => 'mailto:release-check@example.invalid',
    'publicKey' => $storedPublicKey,
    'privateKey' => $storedPrivateKey,
]);
$headers = Minishlink\WebPush\VAPID::getVapidHeaders(
    'https://push.example.invalid',
    $vapid['subject'],
    $vapid['publicKey'],
    $vapid['privateKey'],
    Minishlink\WebPush\ContentEncoding::aes128gcm,
);

// The header reads "vapid t=<ticket>, k=<public key>"; the ticket has three
// parts: header.claims.signature.
$authorization = $headers['Authorization'] ?? null;
if (!is_string($authorization)) {
    failJwtCheck('web-push made no Authorization header.');
}
if (preg_match('/^vapid t=([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+),/', $authorization, $parts) !== 1) {
    failJwtCheck('web-push made no VAPID ticket.');
}
$ticketHeader = json_decode(decodeBase64Url($parts[1]), true);
if (!is_array($ticketHeader) || ($ticketHeader['alg'] ?? '') !== 'ES256') {
    failJwtCheck('the VAPID ticket is not signed with ES256.');
}
// An ES256 signature is always 64 bytes (two 32-byte numbers).
if (strlen(decodeBase64Url($parts[3])) !== 64) {
    failJwtCheck('the VAPID ticket has no valid ES256 signature.');
}

echo 'JWT check passed (A241): ' . count($unsafeClasses) . " unsafe classes absent, VAPID signed with ES256.\n";
