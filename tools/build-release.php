<?php

/**************************
 * BUILDS THE RELEASE ZIP *
 **************************/

/**
 * Builds the release zip.
 *
 * The zip holds everything a host needs, so no Composer, npm or shell is
 * needed there: the code, the templates, the migrations, public/ with
 * its JavaScript and vendored libraries, vendor/ installed with --no-dev, and
 * every .htaccess file. It never holds tests/, tools/, docs/ or development
 * packages; the build stops with exit code 1 if it would.
 *
 * Run from the project root:
 *     php tools/build-release.php [--composer="php tools/composer.phar"]
 * Result: build/phpchess-<version>.zip, with one top folder "phpchess".
 */

declare(strict_types=1);

/***************************
 * BUILD RELEASE: SETTINGS *
 ***************************/

/** What goes into the release, relative to the project root. */
$includedPaths = [
    '.htaccess', 'LICENSE', 'README.md', 'composer.json', 'composer.lock',
    'public', 'src', 'templates', 'migrations', 'lang', 'skins',
    'config/.htaccess', 'storage/.htaccess', 'storage/logs/.gitkeep',
];

/** Never released, even when inside an included folder. */
$excludedPaths = ['public/proof', 'templates/local', 'config/config.php', 'config/secret.key'];

/** Folders that must not be in the release. */
$forbiddenFolders = ['tests', 'tools', 'docs', '.github', 'vendor/phpunit', 'vendor/phpstan'];

/**
 * The only outside packages a release may hold. Every package more is one
 * more thing that can have a weakness, alone or together with another, so
 * the build stops when any other package turns up, also one that an update
 * of an allowed package brings along.
 */
$allowedPackages = ['phpmailer/phpmailer'];

/**
 * Parts of PHPMailer that phpChess never uses: reading mail (POP3), signing in
 * at Google or Microsoft (OAuth), and its translated error texts. They are
 * deleted from the release: code that is not there can't be misused.
 */
$unusedVendorPaths = [
    'vendor/phpmailer/phpmailer/get_oauth_token.php',
    'vendor/phpmailer/phpmailer/language',
    'vendor/phpmailer/phpmailer/src/DSNConfigurator.php',
    'vendor/phpmailer/phpmailer/src/OAuth.php',
    'vendor/phpmailer/phpmailer/src/OAuthTokenProvider.php',
    'vendor/phpmailer/phpmailer/src/POP3.php',
];

$composerCommand = 'composer';
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--composer=')) {
        $composerCommand = substr($argument, strlen('--composer='));
    }
}

$projectRoot = dirname(__DIR__);
require $projectRoot . '/src/Version.php';
$version = PhpChess\Version::CURRENT;

$buildFolder = $projectRoot . '/build';
$stagingFolder = $buildFolder . '/release';
$releaseFolder = $stagingFolder . '/phpchess';
$zipPath = $buildFolder . "/phpchess-{$version}.zip";

/**********************************
 * BUILD RELEASE: STOP WITH ERROR *
 **********************************/

/** Prints the message and stops the build with an error. */
function stopWithError(string $message): never
{
    fwrite(STDERR, "Release build failed: {$message}\n");
    exit(1);
}

/********************************
 * BUILD RELEASE: DELETE FOLDER *
 ********************************/

/** Deletes a folder with everything in it. */
function deleteFolder(string $folder): void
{
    if (!is_dir($folder)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
        if (!$item instanceof SplFileInfo) {
            continue;
        }
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($folder);
}

/****************************
 * BUILD RELEASE: COPY PATH *
 ****************************/

/**
 * Copies a file or a folder, skipping the excluded paths.
 *
 * @param list<string> $excludedPaths (PHPStan strict code check)
 */
function copyPath(string $projectRoot, string $relativePath, string $targetRoot, array $excludedPaths): void
{
    if (in_array($relativePath, $excludedPaths, true)) {
        return;
    }

    $source = $projectRoot . '/' . $relativePath;
    $target = $targetRoot . '/' . $relativePath;

    if (is_file($source)) {
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        copy($source, $target);

        return;
    }
    if (!is_dir($source)) {
        stopWithError("{$relativePath} does not exist.");
    }

    foreach (scandir($source) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            copyPath($projectRoot, $relativePath . '/' . $entry, $targetRoot, $excludedPaths);
        }
    }
}

/*******************************************************************
 * BUILD RELEASE: 1. A CLEAN STAGING FOLDER WITH THE RELEASE FILES *
 *******************************************************************/

echo "Building phpChess {$version}\n";
deleteFolder($stagingFolder);
if (is_file($zipPath)) {
    unlink($zipPath);
}
mkdir($releaseFolder, 0755, true);

foreach ($includedPaths as $relativePath) {
    copyPath($projectRoot, $relativePath, $releaseFolder, $excludedPaths);
}

/**********************************************************
 * BUILD RELEASE: 2. VENDOR/ WITHOUT DEVELOPMENT PACKAGES *
 **********************************************************/

$command = $composerCommand . ' install --no-dev --no-interaction --no-progress --working-dir='
    . escapeshellarg($releaseFolder);
echo "Running: {$command}\n";
passthru($command, $exitCode);
if ($exitCode !== 0) {
    stopWithError('composer install --no-dev failed.');
}
file_put_contents(
    $releaseFolder . '/vendor/.htaccess',
    "# phpChess: this folder is private and never served to the web (A17, INS-04).\nRequire all denied\n",
);

/*********************************************************
 * BUILD RELEASE: 2B. REMOVING UNUSED PARTS OF PHPMAILER *
 *********************************************************/

foreach ($unusedVendorPaths as $relativePath) {
    $path = $releaseFolder . '/' . $relativePath;
    if (is_dir($path)) {
        deleteFolder($path);
    } elseif (is_file($path)) {
        unlink($path);
    }
    echo "Removed, not used: {$relativePath}\n";
}

/******************************************
 * BUILD RELEASE: 3. CHECKING THE RELEASE *
 ******************************************/

foreach ($forbiddenFolders as $folder) {
    if (file_exists($releaseFolder . '/' . $folder)) {
        stopWithError("{$folder}/ must not be in the release (K10).");
    }
}

$installedFile = $releaseFolder . '/vendor/composer/installed.json';
$installed = is_file($installedFile) ? json_decode((string) file_get_contents($installedFile), true) : null;
if (!is_array($installed) || ($installed['dev'] ?? true) !== false || ($installed['dev-package-names'] ?? []) !== []) {
    stopWithError('vendor/ contains development packages (K10).');
}

// Only the allowed packages.
$packages = $installed['packages'] ?? null;
if (!is_array($packages)) {
    stopWithError('vendor/composer/installed.json lists no packages.');
}
foreach ($packages as $package) {
    $packageName = is_array($package) && is_string($package['name'] ?? null) ? $package['name'] : 'a package without a name';
    if (!in_array($packageName, $allowedPackages, true)) {
        stopWithError("{$packageName} is not an allowed package.");
    }
}

// The parts of PHPMailer that send mail must still be there.
foreach (['PHPMailer', 'SMTP', 'Exception'] as $className) {
    if (!is_file($releaseFolder . "/vendor/phpmailer/phpmailer/src/{$className}.php")) {
        stopWithError("PHPMailer's {$className}.php is missing.");
    }
}

/*****************************
 * BUILD RELEASE: 4. THE ZIP *
 *****************************/

$zip = new PharData($zipPath, 0, null, Phar::ZIP);
$zip->buildFromDirectory($stagingFolder);

echo "Release written: {$zipPath}\n";
