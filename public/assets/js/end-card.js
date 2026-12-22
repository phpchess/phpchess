/****************
 * THE END CARD *
 ****************/

/**
 * The end card: every activity ends on a positive note.
 *
 * When a game, puzzle, piece trainer or review ends, a card is laid over
 * the middle of the board: the tutor's face, a headline, one line naming
 * a fact (the positive pattern: what went well first, never a
 * grade) and one or two buttons for what comes next. A tap on "Close"
 * (or outside the buttons, or Escape) closes it, so the board is seen again.
 *
 * The faces and texts come from the page's body, data-end-card (JSON,
 * written by PageRenderer for every page): { faces: {mood: address},
 * texts: {key: text} }. Plain ES module, no library.
 *
 * Use:
 *   import {showEndCard, endText} from '../end-card.js';
 *   showEndCard(boardElement, {mood: 'win', headline: endText('end.win'), line: '...',
 *       buttons: [{label: endText('end.to_review'), onClick: () => ...}]});
 *
 * Loaded in many places, among them board/game-page.js,
 * learn/piece-trainer.js and learn/puzzles.js.
 */

const data = JSON.parse(document.body.dataset.endCard || '{"faces":{},"texts":{}}');

/*****************************
 * END CARD SCRIPT: END TEXT *
 *****************************/

/** A text of the end card with {name} filled in. */
export function endText(key, values = {}) {
    let text = data.texts[key] || key;
    for (const [name, value] of Object.entries(values)) {
        text = text.replaceAll('{' + name + '}', String(value));
    }
    return text;
}

/***********************************
 * END CARD SCRIPT: CLOSE END CARD *
 ***********************************/

/** Removes the card from the board, if one is shown. */
export function closeEndCard(anchor) {
    const card = anchor.querySelector(':scope > .end-card');
    if (card !== null) {
        card.remove();
    }
}

/**********************************
 * END CARD SCRIPT: SHOW END CARD *
 **********************************/

/**
 * Shows the card over the anchor (the board's frame).
 *
 * @param {HTMLElement} anchor   the element the card covers, usually the board
 * @param {Object} card          {mood: 'win'|'found'|'loss'|'neutral', headline, line,
 *                               buttons: [{label, onClick} or {label, href}]}
 */
export function showEndCard(anchor, card) {
    closeEndCard(anchor);
    anchor.classList.add('has-end-card');

    const box = document.createElement('section');
    box.className = 'end-card';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-live', 'polite');

    // The tutor's face for the mood.
    const face = document.createElement('img');
    face.className = 'end-card-face';
    face.src = data.faces[card.mood] || data.faces.neutral || '';
    face.alt = '';
    face.width = 72;
    face.height = 72;
    box.appendChild(face);

    const headline = document.createElement('h2');
    headline.className = 'end-card-headline';
    headline.textContent = card.headline;
    box.appendChild(headline);

    if (card.line) {
        const line = document.createElement('p');
        line.className = 'end-card-line';
        line.textContent = card.line;
        box.appendChild(line);
    }

    // What comes next, then "Close".
    const row = document.createElement('div');
    row.className = 'end-card-buttons';
    for (const button of card.buttons || []) {
        row.appendChild(makeButton(button, 'button'));
    }
    row.appendChild(makeButton({label: endText('end.close'), onClick: () => closeEndCard(anchor)}, 'button button-secondary'));
    box.appendChild(row);

    anchor.appendChild(box);
    const first = row.querySelector('a, button');
    if (first) {
        first.focus();
    }
    box.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeEndCard(anchor);
        }
    });
}

/** A link (href) or a button (onClick) for the card. */
function makeButton(button, className) {
    const element = document.createElement(button.href ? 'a' : 'button');
    element.className = className;
    element.textContent = button.label;
    if (button.href) {
        element.href = button.href;
    } else {
        element.type = 'button';
        element.addEventListener('click', button.onClick);
    }
    return element;
}

/**********************************
 * END CARD SCRIPT: GAME END CARD *
 **********************************/

/**
 * The words for a finished game, from the player's side:
 * a win, a draw or a loss, warm in casual and learning games, calm in a
 * rated game against a person (they see each other's pages, Q4).
 * outcome: 'win' | 'draw' | 'loss'; moves: the player's moves.
 */
export function gameEndCard(outcome, moves, isRatedAgainstPerson) {
    if (isRatedAgainstPerson) {
        return {
            mood: outcome === 'win' ? 'win' : 'neutral',
            headline: endText('end.rated_' + outcome),
            line: endText('end.rated_line', {moves: moves}),
        };
    }
    const moods = {win: 'win', draw: 'found', loss: 'loss'};
    return {mood: moods[outcome], headline: endText('end.' + outcome), line: endText('end.' + outcome + '_line', {moves: moves})};
}

/******************************
 * END CARD SCRIPT: POST FORM *
 ******************************/

/** Sends a form, as a button of the server's own page would (for "Look at it with me"). */
export function postForm(action, fields) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = action;
    for (const [name, value] of Object.entries(fields)) {
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = name;
        field.value = value;
        form.appendChild(field);
    }
    document.body.appendChild(form);
    form.submit();
}
