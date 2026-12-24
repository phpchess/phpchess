<?php

/*****************************************
 * ONE ICON, DRAWN BY CODE AS INLINE SVG *
 *****************************************/

/**
 * One icon, drawn by code as inline SVG.
 *
 * Use:  <?= $template->render('partials/icon', ['icon' => 'computer']) ?>
 *
 * Every icon is a simple line drawing on a 24 x 24 grid. It uses
 * "currentColor", so it takes the colour of the text or button around it:
 * a new look (skin colours, dark mode) restyles every icon at once, and
 * there are no image files to redraw.
 *
 * To add an icon: add one line to $drawings below, with the name and the
 * SVG shapes. An unknown name draws an empty circle, so a typo is visible
 * but never breaks the page.
 *
 * Variables: $icon (string, the icon's name), $size (int, optional: width and height in pixels, default 24).
 *
 * Shown in many places, among them templates/account/data.php,
 * templates/account/devices.php and templates/account/forgot_password.php.
 */

/**********************************************************************************************
 * TEMPLATE PARTIALS ICON: THE DRAWINGS: NAME => SVG SHAPES (FIXED TEXT, NEVER FROM THE USER) *
 **********************************************************************************************/

$drawings = [
    // Navigation
    'play' => '<path d="M8 5v14l11-7z"/>',
    'games' => '<rect x="3" y="3" width="18" height="18" rx="1"/><path d="M3 12h18M12 3v18"/><path d="M3 3h9v9H3zM12 12h9v9h-9z" fill="currentColor"/>',
    'players' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><circle cx="17" cy="9" r="2.5"/><path d="M16.5 14c2.8 0 5 1.8 5 5"/>',
    'messages' => '<path d="M3 5h18v11H9l-5 4v-4H3z"/>',
    'school' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2.5 9 2.5 12 0v-5"/>',
    'me' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
    'admin' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
    'logout' => '<path d="M14 4h5v16h-5"/><path d="M10 8l-4 4 4 4M6 12h10"/>',
    'login' => '<path d="M10 4H5v16h5"/><path d="M14 8l4 4-4 4M18 12H8"/>',
    'back' => '<path d="M15 5l-7 7 7 7"/>',
    'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
    'check' => '<path d="M4 12.5l5 5L20 6.5"/>',
    // Kinds of game
    'computer' => '<rect x="5" y="7" width="14" height="12" rx="3"/><path d="M12 7V4"/><circle cx="12" cy="3" r="1"/><circle cx="9.5" cy="12.5" r="1.2"/><circle cx="14.5" cy="12.5" r="1.2"/><path d="M10 16h4M2.5 10.5v5M21.5 10.5v5"/>', // a robot's head: a computer player
    'human' => '<circle cx="8" cy="7" r="3"/><circle cx="16" cy="7" r="3"/><path d="M2 20c0-3.3 2.7-6 6-6s6 2.7 6 6M14 14.2c.6-.1 1.3-.2 2-.2 3.3 0 6 2.7 6 6"/>',
    'live' => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2M10 2h4"/>',
    'correspondence' => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 6l9 7 9-7"/>',
    'strength' => '<path d="M4 20V14M10 20V10M16 20V6M22 20V3"/>',
    'colour' => '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/>',
    'white' => '<circle cx="12" cy="12" r="8"/>',
    'black' => '<circle cx="12" cy="12" r="8" fill="currentColor"/>',
    'random' => '<circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/>',
    'rated' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
    'more' => '<circle cx="5" cy="12" r="1.5" fill="currentColor"/><circle cx="12" cy="12" r="1.5" fill="currentColor"/><circle cx="19" cy="12" r="1.5" fill="currentColor"/>',
    'news' => '<path d="M4 9v6h3l6 4V5L7 9z"/><path d="M17 9c1.3 1.6 1.3 4.4 0 6"/>',
    'rules' => '<path d="M13 2.5l8.5 8.5-3 3L10 5.5z"/><path d="M12.5 10.5L4 19"/><path d="M3 21.5h10"/>', // a gavel: head, handle, block
    'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    'stats' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-6"/>',
    // Tournaments
    'trophy' => '<path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 6H4a3 3 0 0 0 3 4M17 6h3a3 3 0 0 1-3 4"/><path d="M12 14v4M8 21h8M9 18h6"/>', // a cup
    'bracket' => '<path d="M3 5h5v4H3M3 15h5v4H3M8 7h3v10H8M11 12h4M15 9h6v6h-6z"/>', // a knockout bracket
    'swiss' => '<path d="M10 3h4v7h7v4h-7v7h-4v-7H3v-4h7z"/>', // a cross
    'circle' => '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="4" r="1.5" fill="currentColor"/><circle cx="19" cy="15" r="1.5" fill="currentColor"/><circle cx="5" cy="15" r="1.5" fill="currentColor"/>', // everyone meets everyone
    'league' => '<path d="M4 5h16M4 12h16M4 19h16"/><path d="M8 3l-2 2 2 2M16 17l2 2-2 2"/>', // divisions, up and down
    'away' => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
    'calendar' => '<rect x="3" y="5" width="18" height="16" rx="1"/><path d="M3 10h18M8 3v4M16 3v4"/>', // a calendar page
    'search' => '<circle cx="10" cy="10" r="6"/><path d="M14.5 14.5L20 20"/>', // a magnifying glass
    'check_in' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>', // a ticked circle
    'flag' => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
    'pause' => '<path d="M8 5v14M16 5v14"/>',
    'grip' => '<path d="M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01" stroke-width="3"/>', // six dots: take hold here to drag
    'add' => '<path d="M12 5v14M5 12h14"/>',
    'up' => '<path d="M5 15l7-7 7 7"/>',
    'down' => '<path d="M5 9l7 7 7-7"/>',
    'undo' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
    'download' => '<path d="M12 4v12M7 11l5 5 5-5"/><path d="M4 20h16"/>',
    // Learning
    'learn' => '<path d="M4 4h6a2 2 0 0 1 2 2v14a2 2 0 0 0-2-2H4z"/><path d="M20 4h-6a2 2 0 0 0-2 2v14a2 2 0 0 1 2-2h6z"/>', // an open book
    'puzzle' => '<path d="M5 8h3a2 2 0 1 1 4 0h3v3a2 2 0 1 1 0 4v4H5v-4a2 2 0 1 0 0-4z"/>', // a puzzle piece
    'tv' => '<rect x="3" y="6" width="18" height="13" rx="1"/><path d="M8 2l4 4 4-4"/>',
    'upload' => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/>',
    'next' => '<path d="M9 5l7 7-7 7"/>',
    'previous' => '<path d="M15 5l-7 7 7 7"/>',
    // Whose turn: a filled triangle pointing at the player to move.
    'turn-left' => '<path d="M16 5L7 12l9 7z" fill="currentColor"/>',
    'turn-right' => '<path d="M8 5l9 7-9 7z" fill="currentColor"/>',
    'first' => '<path d="M17 5l-7 7 7 7M7 5v14"/>',
    'last' => '<path d="M7 5l7 7-7 7M17 5v14"/>',
    'remove' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
    'hint' => '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9V16h7v-2.1A6 6 0 0 0 12 3z"/>',
    // The seven replay controls: |<<  <<  <  =  >  >>  >>|
    'replay-first' => '<path d="M5 5v14M13 6l-6 6 6 6M20 6l-6 6 6 6"/>',
    'replay-back' => '<path d="M12 6l-6 6 6 6M19 6l-6 6 6 6"/>',
    'replay-play-back' => '<path d="M17 5v14L6 12z"/>',
    'replay-stop' => '<path d="M6 9h12M6 15h12"/>',
    'replay-play' => '<path d="M7 5v14l11-7z"/>',
    'replay-forward' => '<path d="M5 6l6 6-6 6M12 6l6 6-6 6"/>',
    'replay-last' => '<path d="M4 6l6 6-6 6M11 6l6 6-6 6M19 5v14"/>',
    'replay-fast' => '<path d="M3 5v14l9-7zM12 5v14l9-7z"/>', // play forward quickly (the game page)

    // The game page's tools
    'flip' => '<path d="M7 20V4M3 8l4-4 4 4M17 4v16M13 16l4 4 4-4"/>', // flip the board: an arrow up and an arrow down
    'planning' => '<rect x="3" y="3" width="18" height="18"/><path d="M3 3h9v9H3zM12 12h9v9h-9z" fill="currentColor"/>', // the planning board: four squares
    'replay' => '<path d="M3 12a9 9 0 1 0 2.6-6.4L3 8M3 3v5h5"/>', // replay the game: a circular arrow
    'abort' => '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>', // abort the game: a crossed circle

    // Actions on buttons: every button is an icon with a hover text
    'save' => '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/>', // a floppy disk
    'send' => '<path d="M3 11l18-8-8 18-2-8z"/><path d="M11 13l10-10"/>', // a paper plane
    'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6"/>', // a bin
    'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13 7l4 4"/>', // a pencil
    'print' => '<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="1"/><path d="M7 14h10v7H7z"/>', // a printer
    'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3M14 9l2 2"/>', // a key: passwords
    'refresh' => '<path d="M20 12a8 8 0 1 1-2.3-5.7L20 8"/><path d="M20 3v5h-5"/>', // a circular arrow: again, renew
    'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>', // show
    'mail' => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 6l9 7 9-7"/>', // an envelope
    'decide' => '<path d="M12 3v18M7 21h10M4 7h16M6 7l-3 7h6zM18 7l-3 7h6z"/>', // scales: decide, adjudicate
    'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 21h4"/>', // notifications
    'filter' => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>', // a funnel
    'user-add' => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M19 8v6M16 11h6"/>', // add a person
    'user-remove' => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7M16 11h6"/>', // remove a person
    'import' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 17v4h16v-4"/>', // bring in from outside
    'paste' => '<rect x="5" y="4" width="14" height="17" rx="1"/><path d="M9 4V2h6v2M9 10h6M9 14h6"/>', // a clipboard
    'card' => '<rect x="3" y="5" width="18" height="14" rx="1"/><circle cx="8" cy="11" r="2"/><path d="M5 16c0-1.5 1.5-2.5 3-2.5s3 1 3 2.5M13 10h5M13 14h4"/>', // a login card
    'device' => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>', // a phone: devices
    'archive' => '<rect x="3" y="4" width="18" height="5"/><path d="M5 9v11h14V9M10 13h4"/>', // a box: archive
    'count' => '<path d="M5 4v16M10 4v16M15 4v16M3 15l17-6"/>', // tally marks: count
    'test' => '<path d="M9 3h6M10 3v6l-5 10a1 1 0 0 0 1 2h12a1 1 0 0 0 1-2l-5-10V3"/>', // a test tube: try it
    'later' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>', // a clock: later
    'start' => '<path d="M6 4v16l14-8z"/>', // start
    'leave' => '<path d="M14 4h6v16h-6M10 8l-4 4 4 4M6 12h10"/>', // leave
    'join' => '<path d="M10 4H4v16h6M14 8l4 4-4 4M18 12H8"/>', // join

    // Study board
    'ladder' => '<path d="M7 3v18M17 3v18M7 7h10M7 12h10M7 17h10"/>', // the ladder
    'study_board' => '<rect x="3" y="3" width="14" height="14"/><path d="M3 10h14M10 3v14"/><path d="M14 21l7-7"/><path d="M17 21h4v-4"/>',
    'arrow' => '<path d="M5 19L19 5M11 5h8v8"/>',
    'promote' => '<path d="M12 20V6M6 12l6-6 6 6M5 3h14"/>',
    'comment' => '<path d="M4 5h16v11H10l-5 4v-4H4z"/><path d="M8 9h8M8 12h5"/>',
    // Game analysis and review: our own drawings
    'analysis' => '<circle cx="10" cy="10" r="6"/><path d="M14.5 14.5L21 21"/><path d="M7.5 11.5l2-2 1.5 1.5 2-3"/>', // a magnifying glass over a line
    'review' => '<path d="M3 21v-8h3v8z"/><path d="M6 13l3-5V5.5a1.5 1.5 0 0 1 3 0V11h4.5a1.5 1.5 0 0 1 1.5 1.8l-1.2 6.6A2 2 0 0 1 14.8 21H6"/><path d="M14 2h8v5h-4l-2 2V7h-2z"/>', // a thumbs-up with a speech bubble
    'erase' =>'<path d="M7 20h12M5 14l8-8 6 6-6 6H9z"/>',
];

$shapes = $drawings[$icon] ?? '<circle cx="12" cy="12" r="8"/>';
$pixels = $size ?? 24;
$svgHtml = '<svg class="icon icon-' . htmlspecialchars($icon, ENT_QUOTES) . '" width="' . (int) $pixels . '" height="' . (int) $pixels
    . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'
    . ' aria-hidden="true" focusable="false">' . $shapes . '</svg>';
?>
<?= $svgHtml ?>
