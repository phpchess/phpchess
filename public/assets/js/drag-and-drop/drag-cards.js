/********************************
 * DRAGGING CARDS BETWEEN LISTS *
 ********************************/

/**
 * Dragging cards between lists, with a mouse, a pen or a finger.
 *
 * The card itself moves through the lists while it is dragged, so the
 * person always sees where it will land. With a mouse a drag starts after a
 * few pixels. With a finger the card must be held for a moment first, so a
 * normal swipe still scrolls the page.
 *
 * Buttons and links on a card keep working; a drag never starts on them.
 * The dragged card has the class "is-dragged".
 *
 * Use:
 *   import {letCardsBeDragged} from '../drag-and-drop/drag-cards.js';
 *   letCardsBeDragged(lists, {onStart: () => ..., onEnd: (wasCancelled) => ...});
 *
 * Loaded by tournament/league-editor.js.
 */

const HOLD_MILLISECONDS = 150;  // how long a finger rests on a card before it is picked up
const START_PIXELS = 5;         // how far a mouse moves before the drag starts; a finger that moves this far is scrolling
const EDGE_PIXELS = 60;         // this close to the top or bottom of the window the page scrolls along
const SCROLL_PIXELS = 12;       // how far it scrolls with each movement

/*******************************************
 * DRAG CARDS SCRIPT: LET CARDS BE DRAGGED *
 *******************************************/

/** Makes the children of the given lists draggable, within a list and between them. */
export function letCardsBeDragged(lists, {onStart, onEnd}) {
    let card = null;         // the card the pointer went down on
    let isDragging = false;
    let holdTimer = 0;
    let startX = 0;
    let startY = 0;

    lists.forEach((list) => list.addEventListener('pointerdown', press));
    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', () => release(false));
    document.addEventListener('pointercancel', () => release(true));
    // Without this the browser scrolls the page under the finger and ends the drag.
    document.addEventListener('touchmove', (event) => {
        if (isDragging) {
            event.preventDefault();
        }
    }, {passive: false});
    // A long press opens a menu on phones; not while a card is held.
    document.addEventListener('contextmenu', (event) => {
        if (isDragging) {
            event.preventDefault();
        }
    });

    function press(event) {
        if (!event.isPrimary || event.button !== 0 || event.target.closest('button, a, input') !== null) {
            return;
        }
        card = Array.from(event.currentTarget.children).find((child) => child.contains(event.target)) ?? null;
        if (card === null) {
            return;
        }
        startX = event.clientX;
        startY = event.clientY;
        if (event.pointerType === 'touch') {
            holdTimer = setTimeout(() => pickUp(event.pointerId), HOLD_MILLISECONDS);
        }
    }

    function move(event) {
        if (card === null || !event.isPrimary) {
            return;
        }
        if (!isDragging) {
            if (Math.hypot(event.clientX - startX, event.clientY - startY) < START_PIXELS) {
                return;
            }
            if (event.pointerType === 'touch') {
                release(false);
                return;
            }
            pickUp(event.pointerId);
        }
        scrollNearTheEdge(event.clientY);
        placeCard(card, lists, event.clientX, event.clientY);
    }

    function pickUp(pointerId) {
        isDragging = true;
        card.classList.add('is-dragged');
        // The page keeps getting the pointer's events, although the card changes its place.
        document.documentElement.setPointerCapture(pointerId);
        onStart();
    }

    function release(wasCancelled) {
        clearTimeout(holdTimer);
        const wasDragging = isDragging;
        if (wasDragging) {
            card.classList.remove('is-dragged');
        }
        card = null;
        isDragging = false;
        if (wasDragging) {
            onEnd(wasCancelled);
        }
    }
}

/******************************************
 * DRAG CARDS SCRIPT: WHERE THE CARD GOES *
 ******************************************/

/** Puts the card into the list under the pointer, before the first card whose middle is below it. */
function placeCard(card, lists, x, y) {
    const list = lists.find((candidate) => {
        const area = candidate.getBoundingClientRect();
        return x >= area.left && x <= area.right && y >= area.top && y <= area.bottom;
    });
    if (list === undefined) {
        return;
    }
    const nextCard = Array.from(list.children).find((other) => {
        const area = other.getBoundingClientRect();
        return other !== card && y < area.top + area.height / 2;
    }) ?? null;
    const isThereAlready = card.parentElement === list && (nextCard === null ? list.lastElementChild === card : card.nextElementSibling === nextCard);
    if (!isThereAlready) {
        list.insertBefore(card, nextCard);
    }
}

function scrollNearTheEdge(y) {
    if (y < EDGE_PIXELS) {
        window.scrollBy(0, -SCROLL_PIXELS);
    } else if (y > window.innerHeight - EDGE_PIXELS) {
        window.scrollBy(0, SCROLL_PIXELS);
    }
}
