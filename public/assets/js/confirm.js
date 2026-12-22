/********************************************************
 * ASKING BEFORE A BUTTON WITH BIGGER CONSEQUENCES ACTS *
 ********************************************************/

/**
 * Asking before a button with bigger consequences acts: a new game,
 * resigning, deleting, sending to everyone ...
 *
 * A button (or a form) with the attribute data-confirm asks first: a small
 * pop-up shows the button's icon and hover text as the question, with a
 * green tick (yes) and a red X (no). Yes goes on as if the button was
 * pressed; no or Escape does nothing.
 *
 *   <button type="submit" class="icon-button" title="Resign" aria-label="Resign" data-confirm>...</button>
 *   <form ... data-confirm="Remove this board?">   (a form may give its own question)
 *
 * Other scripts can ask the same way: await askToConfirm('Delete this move?').
 *
 * The pop-up is <dialog id="confirm-pop-up"> in layout.php.
 *
 * Loaded by study/study-board.js and templates/layout.php.
 */

/**********************************
 * CONFIRM SCRIPT: ASK TO CONFIRM *
 **********************************/

/**
 * Shows the question and waits for the answer.
 *
 * question:  the text to show
 * iconHtml:  optional, the button's own icon (copied from the page, never from outside)
 * Returns a Promise of true (yes) or false (no).
 */
export function askToConfirm(question, iconHtml = '') {
    const popUp = document.getElementById('confirm-pop-up');
    if (popUp === null) {
        return Promise.resolve(window.confirm(question));
    }
    popUp.querySelector('[data-confirm-question]').textContent = question;
    popUp.querySelector('[data-confirm-icon]').innerHTML = iconHtml;

    return new Promise((resolve) => {
        popUp.addEventListener('close', () => resolve(popUp.returnValue === 'yes'), {once: true});
        popUp.returnValue = 'no';
        popUp.showModal();
    });
}

/** The question for a button: its own data-confirm text, else its hover text with "?". */
function questionFor(element) {
    if (element.dataset.confirm !== undefined && element.dataset.confirm !== '') {
        return element.dataset.confirm;
    }
    const label = element.getAttribute('aria-label') || element.title || element.textContent.trim();

    return document.getElementById('confirm-pop-up')?.dataset.textQuestion.replace('{action}', label) ?? label;
}

/** The icon inside a button, to show in the pop-up. */
function iconOf(element) {
    const icon = element.querySelector('svg.icon');

    return icon === null ? '' : icon.outerHTML;
}

/*******************************************************
 * CONFIRM SCRIPT: BUTTONS AND FORMS WITH DATA-CONFIRM *
 *******************************************************/

/** Set while a confirmed press goes on, so the second click is not asked again. */
const confirmed = new WeakSet();

document.addEventListener('click', async (event) => {
    const button = event.target.closest('button[data-confirm], a[data-confirm]');
    if (button === null || confirmed.has(button)) {
        return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    if (await askToConfirm(questionFor(button), iconOf(button))) {
        confirmed.add(button);
        button.click();
        confirmed.delete(button);
    }
}, true);

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.confirm === undefined || confirmed.has(form)) {
        return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter ?? null;
    if (await askToConfirm(questionFor(form), submitter === null ? '' : iconOf(submitter))) {
        confirmed.add(form);
        form.requestSubmit(submitter);
        confirmed.delete(form);
    }
}, true);
