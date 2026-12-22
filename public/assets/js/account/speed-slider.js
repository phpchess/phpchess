/*************************************************
 * THE MOVE SPEED SLIDER ON THE PREFERENCES PAGE *
 *************************************************/

/**
 * The move speed slider on the preferences page: the number beside
 * the slider follows it ("1.5 s") while it is moved. The site's
 * Content-Security-Policy allows no scripts inside the page, so this small
 * file does it.
 *
 * Loaded by templates/account/preferences.php.
 */

for (const slider of document.querySelectorAll('.speed-slider input[type="range"]')) {
    const shown = slider.parentElement.querySelector('output');
    slider.addEventListener('input', () => {
        shown.value = Number(slider.value).toFixed(1) + ' s';
    });
}
