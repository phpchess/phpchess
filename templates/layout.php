<?php

/***************************************
 * THE FRAME OF EVERY PAGE OF THE SITE *
 ***************************************/

/**
 * The frame of every page of the site (mobile first, accessibility, skins).
 *
 * Variables:
 *   $title (string)          the page's name, already translated: the browser tab and the top bar
 *   $pageIcon (string)       the page's own icon, or '' for its menu section's icon
 *   $contentHtml (string)    the page itself, already rendered and escaped
 *   $siteName (string), $basePath (string), $csrfToken (string), $language (string)
 *   $user (User|null)        the logged-in account
 *   $skin (Skin)             the active skin (logo, layout)
 *   $colourScheme (string)   "auto", "light" or "dark" (the member's choice)
 *   $boardTheme (string)     the member's board colours (green, brown, blue, grey): mini boards and the board
 *   $flashMessages (list of array{type: string, text: string})
 *   $currentPath (string)    to mark the current menu item
 *   $myMoveCount (int)       games waiting for the member's move: the badge on Play and the app badge
 *   $unreadMessageCount (int) the badge on Messages
 *   $menuSwitches (array)    which switched features to show: messages, school, players, push
 *   $serverMessage (array{id, title, body}|null) the admin's server message
 *   $isWide (bool)           a wider page (the dashboard)
 *   $showStrengthTestPopUp (bool) the strength test pop-up after the first login
 *   $reviewTutorPlace (string) above or below: the review's tutor row
 *   $moveSpeedMilliseconds (int) between moves that play by themselves
 *   $moveList (string)       auto, show or hide: the move list beside replay boards
 *   $endCardJson (string)    faces and texts of the end card, end-card.js
 *   $t (Translator)
 *
 * The page links the app manifest and registers the service worker, both from this site only.
 * Raw HTML is only printed from variables whose names end in "Html".
 *
 * Shown by Skin and PageRenderer.
 */

/*********************************************************************************************
 * TEMPLATE LAYOUT: THE MAIN MENU: PATH, TEXT KEY, ICON, BADGE (SHOWN ONLY WHEN SWITCHED ON) *
 *********************************************************************************************/

$isOn = fn (string $name): bool => ($menuSwitches[$name] ?? false) === true;
$menuItems = [
    ['path' => '/play', 'key' => 'layout.play', 'icon' => 'play', 'badge' => $myMoveCount, 'shown' => true],
    ['path' => '/games', 'key' => 'layout.my_games', 'icon' => 'games', 'badge' => 0, 'shown' => true],
    ['path' => '/messages', 'key' => 'layout.messages', 'icon' => 'messages', 'badge' => $unreadMessageCount, 'shown' => $isOn('messages')],
    ['path' => '/players', 'key' => 'layout.players', 'icon' => 'players', 'badge' => 0, 'shown' => true],
    ['path' => '/tournaments', 'key' => 'layout.tournaments', 'icon' => 'trophy', 'badge' => 0, 'shown' => true],
    ['path' => '/learn', 'key' => 'layout.learn', 'icon' => 'learn', 'badge' => 0, 'shown' => true],
    ['path' => '/rules', 'key' => 'layout.rules', 'icon' => 'rules', 'badge' => 0, 'shown' => true],
    ['path' => '/account', 'key' => 'layout.me', 'icon' => 'me', 'badge' => 0, 'shown' => true, 'href' => '/account/preferences'],
];
$isInSection = fn (string $sectionPath): bool => $currentPath === $sectionPath || str_starts_with($currentPath, $sectionPath . '/');
$isAdminPage = $isInSection('/admin');

/********************************************************************************
 * TEMPLATE LAYOUT: THE PAGE'S ICON IN THE TOP BAR: ITS OWN, ELSE ITS SECTION'S *
 ********************************************************************************/

$titleIcon = $pageIcon;
if ($titleIcon === '') {
    foreach ($menuItems as $item) {
        if ($isInSection($item['path'])) {
            $titleIcon = $item['icon'];
        }
    }
    if ($isAdminPage) {
        $titleIcon = 'admin';
    } elseif ($isInSection('/school')) {
        $titleIcon = 'school';
    }
}
$bodyClasses = 'layout-' . $skin->layout . ' board-theme-' . $boardTheme
    . ($user !== null ? ' has-nav' : '') . ($isAdminPage ? ' is-admin-page' : '');
?>
<!doctype html>
<html lang="<?= e($language) ?>"<?php if ($colourScheme !== 'auto') : ?> data-colour-scheme="<?= e($colourScheme) ?>"<?php endif; ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($title) ?> - <?= e($siteName) ?></title>
    <link rel="manifest" href="<?= e($basePath) ?>/manifest.webmanifest">
    <link rel="icon" href="<?= e($basePath) ?>/assets/icons/icon-192.png" sizes="192x192">
    <link rel="apple-touch-icon" href="<?= e($basePath) ?>/assets/icons/apple-touch-icon.png">
    <meta name="theme-color" content="#2f6f4f">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/base.css?v=2">
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/site.css?v=11">
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/play.css?v=23"><?php // ?v=: a new address after a change, so browsers drop the old copy ?>
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/community.css?v=2">
    <?php /* A plain script, not deferred: a folded menu is folded before the page is drawn. */ ?>
    <script src="<?= e($basePath) ?>/assets/js/app/menu-fold.js"></script>
    <script type="module" src="<?= e($basePath) ?>/assets/js/busy-buttons.js"></script>
    <script type="module" src="<?= e($basePath) ?>/assets/js/app/install.js"></script>
    <?php /* The skin comes last, so its colours replace the fallback values in base.css. */ ?>
    <link rel="stylesheet" href="<?= e($basePath) ?>/skin/theme.css">
</head>
<body class="<?= e($bodyClasses) ?>"
      data-base-path="<?= e($basePath) ?>" data-member="<?= $user === null ? 'no' : 'yes' ?>" data-my-move-count="<?= e($user === null ? 0 : $myMoveCount) ?>"
      data-end-card="<?= e($endCardJson) ?>"
      data-move-list="<?= e($moveList) ?>"
      data-review-tutor="<?= e($reviewTutorPlace) ?>"
      data-move-speed="<?= e($moveSpeedMilliseconds) ?>"><?php // the end card's faces and texts?>
<a class="skip-link" href="#main"><?= e($t->text('layout.skip_to_content')) ?></a>

<header class="site-header">
    <a class="site-brand" href="<?= e($basePath) ?>/">
        <?php if ($skin->logoFile !== '') : ?>
            <img src="<?= e($basePath) ?>/skin/logo" alt="" width="32" height="32">
        <?php endif; ?>
        <span><?= e($siteName) ?></span>
    </a>

    <?php /* ===== The page's icon and name, in the middle ===== */ ?>
    <h1 class="header-title"><?php if ($titleIcon !== '') : ?><?= $template->render('partials/icon', ['icon' => $titleIcon]) ?> <?php endif; ?><?= e($title) ?></h1>

    <?php /* ===== A few icon buttons on the right: school, admin, log out (or log in) ===== */ ?>
    <div class="header-actions">
        <?php if ($user === null) : ?>
            <a class="button" href="<?= e($basePath) ?>/login"><?= $template->render('partials/icon', ['icon' => 'login']) ?><?= e($t->text('layout.login')) ?></a>
        <?php else : ?>
            <?php if ($isOn('school') && in_array($user->role, ['teacher', 'admin'], true)) : ?>
                <a class="icon-button" href="<?= e($basePath) ?>/school" title="<?= e($t->text('layout.school')) ?>" aria-label="<?= e($t->text('layout.school')) ?>"<?= str_starts_with($currentPath, '/school') ? ' aria-current="page"' : '' ?>><?= $template->render('partials/icon', ['icon' => 'school']) ?></a>
            <?php endif; ?>
            <?php if ($user->isAdmin()) : ?>
                <a class="icon-button" href="<?= e($basePath) ?>/admin" title="<?= e($t->text('layout.admin')) ?>" aria-label="<?= e($t->text('layout.admin')) ?>"<?= $isAdminPage ? ' aria-current="page"' : '' ?>><?= $template->render('partials/icon', ['icon' => 'admin']) ?></a>
            <?php endif; ?>
            <form method="post" action="<?= e($basePath) ?>/logout">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <button type="submit" class="icon-button" title="<?= e($t->text('layout.logout')) ?>" aria-label="<?= e($t->text('layout.logout')) ?>"><?= $template->render('partials/icon', ['icon' => 'logout']) ?></button>
            </form>
        <?php endif; ?>
    </div>
</header>

<div class="site-frame">
<?php if ($user !== null) : ?>
    <?php /* ===== The main menu: a tab bar at the bottom of a phone, a side bar on wider screens ===== */ ?>
    <nav class="site-nav" aria-label="<?= e($t->text('layout.menu')) ?>">
        <ul>
            <?php foreach ($menuItems as $item) : ?>
                <?php if ($item['shown']) : ?>
                    <?= $template->render('partials/menu_link', [
                        'href' => $basePath . ($item['href'] ?? $item['path']), 'label' => $t->text($item['key']), 'icon' => $item['icon'],
                        'isCurrent' => $isInSection($item['path']), 'badge' => $item['badge'], 't' => $t,
                    ]) ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </nav>
    <?php /* ===== The fold triangle against the menu's divider line, wide screens only; menu-fold.js runs it ===== */ ?>
    <button type="button" class="menu-fold" id="menu-fold" aria-expanded="true"
            title="<?= e($t->text('layout.menu_fold')) ?>" aria-label="<?= e($t->text('layout.menu_fold')) ?>"
            data-text-fold="<?= e($t->text('layout.menu_fold')) ?>" data-text-unfold="<?= e($t->text('layout.menu_unfold')) ?>">
        <?= $template->render('partials/icon', ['icon' => 'turn-left', 'size' => 24]) ?>
    </button>
<?php endif; ?>

<main id="main" class="page<?= $isWide ? ' page-wide' : '' ?><?= $isAdminPage ? ' page-admin' : '' ?>">
    <?php if ($serverMessage !== null) : ?>
        <aside class="server-message" role="note" aria-label="<?= e($t->text('content.server_message')) ?>">
            <strong><?= e($serverMessage['title']) ?></strong>
            <?php if ($serverMessage['body'] !== '') : ?><span><?= e($serverMessage['body']) ?></span><?php endif; ?>
        </aside>
    <?php endif; ?>
    <?php foreach ($flashMessages as $message) : ?>
        <p class="notice-<?= $message['type'] === 'error' ? 'error' : 'success' ?>" role="<?= $message['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($message['text']) ?></p>
    <?php endforeach; ?>

    <?= $contentHtml ?>
</main>
</div>

<?php
// The site-wide news poll: for members, on every page except those
// that ask the server themselves (the Play page, a game, the strength test).
$hasOwnPoll = str_starts_with($currentPath, '/play') || str_starts_with($currentPath, '/games/') || str_starts_with($currentPath, '/strength-test');
?>
<?php if ($user !== null && !$hasOwnPoll) : ?>
    <?php /* Filled and shown by site-news.js when a timed challenge arrives. */ ?>
    <dialog class="pop-up" id="challenge-pop-up"
            data-text-title="<?= e($t->text('site_news.challenge_title')) ?>"
            data-text-details="<?= e($t->text('site_news.challenge_text')) ?>"
            data-text-rated="<?= e($t->text('site_news.rated')) ?>"
            data-text-unrated="<?= e($t->text('site_news.unrated')) ?>"
            data-text-colour-white="<?= e($t->text('site_news.colour.white')) ?>"
            data-text-colour-black="<?= e($t->text('site_news.colour.black')) ?>"
            data-text-colour-random="<?= e($t->text('site_news.colour.random')) ?>">
        <h2 id="challenge-pop-up-title"></h2>
        <p id="challenge-pop-up-details"></p>
        <div class="button-row">
            <form method="post" id="challenge-pop-up-accept">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <button class="icon-button button-yes" type="submit" title="<?= e($t->text('site_news.accept')) ?>" aria-label="<?= e($t->text('site_news.accept')) ?>"><?= $template->render('partials/icon', ['icon' => 'check']) ?></button>
            </form>
            <form method="post" id="challenge-pop-up-decline">
                <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                <button type="submit" class="icon-button button-no" title="<?= e($t->text('site_news.decline')) ?>" aria-label="<?= e($t->text('site_news.decline')) ?>"><?= $template->render('partials/icon', ['icon' => 'close']) ?></button>
            </form>
        </div>
    </dialog>
    <script type="module" src="<?= e($basePath) ?>/assets/js/app/site-news.js"></script>
<?php endif; ?>

<?php if ($showStrengthTestPopUp) : ?>
    <?php /* The strength test pop-up, once after the first login. */ ?>
    <dialog class="pop-up" id="strength-test-pop-up" open>
        <h2><?= e($t->text('strength_test.pop_up_title')) ?></h2>
        <p><?= e($t->text('strength_test.pop_up_text')) ?></p>
        <?php /* A form with method="dialog" closes the pop-up without any script. */ ?>
        <form method="dialog" class="button-row">
            <a class="button" href="<?= e($basePath) ?>/strength-test"><?= $template->render('partials/icon', ['icon' => 'strength']) ?> <?= e($t->text('strength_test.start')) ?></a>
            <button type="submit" class="icon-button" title="<?= e($t->text('strength_test.later')) ?>" aria-label="<?= e($t->text('strength_test.later')) ?>"><?= $template->render('partials/icon', ['icon' => 'later']) ?></button>
        </form>
    </dialog>
<?php endif; ?>

<?php /* ===== Asking first: confirm.js shows this for buttons and forms with data-confirm ===== */ ?>
<dialog class="pop-up confirm-pop-up" id="confirm-pop-up" data-text-question="<?= e($t->text('layout.confirm_question')) ?>">
    <p class="confirm-question"><span data-confirm-icon></span> <strong data-confirm-question></strong></p>
    <form method="dialog" class="button-row confirm-answers">
        <button type="submit" value="yes" class="icon-button button-yes" title="<?= e($t->text('common.yes')) ?>" aria-label="<?= e($t->text('common.yes')) ?>"><?= $template->render('partials/icon', ['icon' => 'check']) ?></button>
        <button type="submit" value="no" class="icon-button button-no" title="<?= e($t->text('common.no')) ?>" aria-label="<?= e($t->text('common.no')) ?>"><?= $template->render('partials/icon', ['icon' => 'close']) ?></button>
    </form>
</dialog>
<script type="module" src="<?= e($basePath) ?>/assets/js/confirm.js"></script>

<footer class="site-footer">
    <p>
        <a href="<?= e($basePath) ?>/faq"><?= e($t->text('content.faq')) ?></a>
        · <a href="<?= e($basePath) ?>/about"><?= e($t->text('about.title')) ?></a>
        · <?= e($t->text('layout.footer')) ?>
    </p>
</footer>
</body>
</html>
