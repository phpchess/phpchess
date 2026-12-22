/*************************
 * THE FOLDING SIDE MENU *
 *************************/

/**
 * The folding side menu: the "<" button on the menu's divider line
 * folds the menu to its icons; folded, it shows ">" and opens it again.
 *
 * The choice is kept on this device (localStorage). This file is a plain
 * script loaded in the page's <head>, so a folded menu is folded before the
 * page is drawn and never jumps. site.css does the rest:
 *   html[data-menu-folded]   the folded look (icons only, names as hover texts).
 *
 * The button: <button id="menu-fold" data-text-fold="..." data-text-unfold="..."> in layout.php.
 *
 * Loaded by templates/layout.php.
 */

'use strict';

/****************************************************************
 * MENU FOLD SCRIPT: BEFORE THE PAGE IS DRAWN: THE SAVED CHOICE *
 ****************************************************************/

const MENU_FOLDED_KEY = 'phpchess.menu-folded';

/** True when the member folded the menu on this device. */
function menuIsSavedFolded() {
    try {
        return window.localStorage.getItem(MENU_FOLDED_KEY) === 'yes';
    } catch (error) {
        // Storage can be switched off (private windows): then the menu stays open.
        return false;
    }
}

if (menuIsSavedFolded()) {
    document.documentElement.dataset.menuFolded = 'yes';
}

/********************************************************
 * MENU FOLD SCRIPT: ONCE THE PAGE IS THERE: THE BUTTON *
 ********************************************************/

/** Shows the fold state on the button: its hover text and screen-reader state. */
function showFoldState(button, isFolded) {
    const text = isFolded ? button.dataset.textUnfold : button.dataset.textFold;
    button.title = text;
    button.setAttribute('aria-label', text);
    button.setAttribute('aria-expanded', isFolded ? 'false' : 'true');
}

/** Folds or opens the menu and remembers the choice. */
function toggleMenu(button) {
    const isFolded = document.documentElement.dataset.menuFolded !== 'yes';
    if (isFolded) {
        document.documentElement.dataset.menuFolded = 'yes';
    } else {
        delete document.documentElement.dataset.menuFolded;
    }
    try {
        window.localStorage.setItem(MENU_FOLDED_KEY, isFolded ? 'yes' : 'no');
    } catch (error) {
        // Not saved: the menu still folds for this page.
    }
    showFoldState(button, isFolded);
}

document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('menu-fold');
    if (button === null) {
        return;
    }
    showFoldState(button, document.documentElement.dataset.menuFolded === 'yes');
    button.addEventListener('click', () => toggleMenu(button));
});
