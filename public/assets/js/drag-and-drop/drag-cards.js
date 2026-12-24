/********************************
 * DRAGGING CARDS BETWEEN LISTS *
 ********************************/

/**
 * Dragging cards between lists, with a mouse, a pen or a finger.
 *
 * What the person sees:
 * - A copy of the card is lifted off the page and follows the pointer.
 * - The card itself stays in the lists as an empty gap: the place where it
 *   will land. The other cards slide aside to make room.
 * - The nearest list takes the card, so nobody has to aim: the whole column
 *   counts, also the empty space below a short list.
 * - Near the top or bottom of the window the page scrolls along by itself,
 *   faster towards the edge.
 * - On release the copy glides into the gap. Escape puts the card back.
 *
 * How a drag starts:
 * - With a mouse or pen: press and move a few pixels.
 * - With a finger on the card's grip: the same.
 * - With a finger elsewhere on the card: hold it for a moment first, so a
 *   normal swipe still scrolls the page.
 * Buttons and links on a card keep working; a drag never starts on them.
 *
 * What the page provides: each list is the child of its column (an element
 * around it), and a card's grip has the attribute data-drag-grip.
 *
 * What the style sheet uses:
 *   .is-drag-gap         the card in the list, drawn as an empty place
 *   .is-drag-copy        the copy under the pointer
 *   .is-drag-target      the column that would take the card
 *   .is-dragging-a-card  on the whole page during a drag
 *
 * Use:
 *   import {letCardsBeDragged, slideCards} from '../drag-and-drop/drag-cards.js';
 *   letCardsBeDragged(lists, {onStart: () => ..., onEnd: (wasCancelled) => ...});
 *   slideCards(lists, () => { ...move cards in the page... });
 *
 * Loaded by tournament/league-editor.js.
 */

const HOLD_MILLISECONDS = 180;    // how long a finger rests on a card before it is lifted
const MOUSE_START_PIXELS = 4;     // how far a mouse, or a finger on the grip, moves before the drag starts
const FINGER_START_PIXELS = 10;   // a finger that moves this far before the card is lifted is scrolling
const EDGE_PIXELS = 90;           // this close to the top or bottom of the window the page scrolls along
const SCROLL_SPEED = 900;         // pixels per second, at the very edge
const SLIDE_MILLISECONDS = 160;   // how long the other cards take to make room, and the copy to land

/*******************************************
 * DRAG CARDS SCRIPT: LET CARDS BE DRAGGED *
 *******************************************/

/** Makes the children of the given lists draggable, within a list and between them. */
export function letCardsBeDragged(lists, {onStart, onEnd}) {
    let card = null;         // the card the pointer went down on
    let copy = null;         // its copy under the pointer; null until the drag starts
    let pointer = null;      // the pointer that holds it: id, x, y and whether it must hold still first
    let start = null;        // where the pointer went down, and where on the card that was
    let holdTimer = 0;
    let lastFrameTime = 0;

    lists.forEach((list) => list.addEventListener('pointerdown', press));
    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', (event) => endFor(event, false));
    document.addEventListener('pointercancel', (event) => endFor(event, true));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && copy !== null) {
            release(true);
        }
    });
    // Without this the browser scrolls the page under the finger and ends the drag.
    document.addEventListener('touchmove', preventWhileDragging, {passive: false});
    // A long press opens a menu on phones; not while a card is held.
    document.addEventListener('contextmenu', preventWhileDragging);

    function preventWhileDragging(event) {
        if (copy !== null) {
            event.preventDefault();
        }
    }

    // --- Before the drag: the pointer is down, but the card has not been lifted ---

    function press(event) {
        if (card !== null || !event.isPrimary || event.button !== 0 || event.target.closest('button, a, input') !== null) {
            return;
        }
        card = Array.from(event.currentTarget.children).find((child) => child.contains(event.target)) ?? null;
        if (card === null || card.classList.contains('is-drag-gap')) { // still landing from the last drag
            card = null;
            return;
        }
        const area = card.getBoundingClientRect();
        const mustHoldFirst = event.pointerType === 'touch' && event.target.closest('[data-drag-grip]') === null;
        pointer = {id: event.pointerId, x: event.clientX, y: event.clientY, mustHoldFirst: mustHoldFirst};
        start = {x: event.clientX, y: event.clientY, insideX: event.clientX - area.left, insideY: event.clientY - area.top};
        if (mustHoldFirst) {
            holdTimer = setTimeout(lift, HOLD_MILLISECONDS);
        }
    }

    function move(event) {
        if (card === null || event.pointerId !== pointer.id) {
            return;
        }
        pointer.x = event.clientX;
        pointer.y = event.clientY;
        if (copy !== null) {
            return; // the next frame moves the copy
        }
        const distance = Math.hypot(pointer.x - start.x, pointer.y - start.y);
        if (pointer.mustHoldFirst && distance >= FINGER_START_PIXELS) {
            release(false);
        } else if (!pointer.mustHoldFirst && distance >= MOUSE_START_PIXELS) {
            lift();
        }
    }

    // --- During the drag: one step for every picture the screen draws ---

    function lift() {
        onStart();
        copy = makeCopy(card);
        card.classList.add('is-drag-gap');
        document.documentElement.classList.add('is-dragging-a-card');
        // The page keeps getting the pointer's events, although the card changes its place.
        document.documentElement.setPointerCapture(pointer.id);
        lastFrameTime = performance.now();
        drawFrame(lastFrameTime);
    }

    function drawFrame(time) {
        if (copy === null) {
            return;
        }
        // After a pause (the window was hidden) the page must not leap: at most a twentieth of a second counts.
        const seconds = Math.min(Math.max(time - lastFrameTime, 0) / 1000, 0.05);
        lastFrameTime = time;
        const scrollStep = scrollSpeed(pointer.y, window.innerHeight) * seconds;
        if (scrollStep !== 0) {
            window.scrollBy({top: scrollStep, behavior: 'instant'});
        }
        followPointer();
        requestAnimationFrame(drawFrame);
    }

    function followPointer() {
        const top = pointer.y - start.insideY;
        putCopyAt(copy, pointer.x - start.insideX, top);
        const list = nearestList(lists, pointer.x, pointer.y);
        markTarget(lists, list);
        placeGap(card, list, lists, top);
    }

    // --- The end: dropped, cancelled, or never started ---

    function endFor(event, wasCancelled) {
        if (card !== null && event.pointerId === pointer.id) {
            if (copy !== null && !wasCancelled) {
                // A quick flick can end before the next frame: the card lands where the pointer let go.
                pointer.x = event.clientX;
                pointer.y = event.clientY;
                followPointer();
            }
            release(wasCancelled);
        }
    }

    function release(wasCancelled) {
        clearTimeout(holdTimer);
        const releasedCard = card;
        const releasedCopy = copy;
        card = null;
        copy = null;
        if (releasedCopy === null) {
            return;
        }
        document.documentElement.classList.remove('is-dragging-a-card');
        markTarget(lists, null);
        onEnd(wasCancelled); // a cancelled card is put back here, so the copy glides to the old place
        landCopy(releasedCopy, releasedCard);
    }
}

/*******************************************
 * DRAG CARDS SCRIPT: THE COPY IN THE HAND *
 *******************************************/

function makeCopy(card) {
    const copy = card.cloneNode(true);
    copy.classList.add('is-drag-copy');
    copy.setAttribute('aria-hidden', 'true');
    copy.style.width = card.offsetWidth + 'px';
    copy.style.height = card.offsetHeight + 'px';
    document.body.appendChild(copy);
    return copy;
}

function putCopyAt(copy, left, top) {
    copy.style.translate = left + 'px ' + top + 'px';
}

/** Lets the copy glide into the gap; then the real card shows again. */
function landCopy(copy, card) {
    const place = card.getBoundingClientRect();
    const landing = copy.animate(
        [{translate: copy.style.translate, scale: getComputedStyle(copy).scale}, {translate: place.left + 'px ' + place.top + 'px', scale: '1'}],
        {duration: slideDuration(), easing: 'ease-out', fill: 'forwards'},
    );
    landing.onfinish = () => {
        copy.remove();
        card.classList.remove('is-drag-gap');
    };
}

/******************************************
 * DRAG CARDS SCRIPT: WHERE THE CARD GOES *
 ******************************************/

/** The list whose column is under the pointer, or else the one closest to it. */
function nearestList(lists, x, y) {
    let nearest = lists[0];
    let shortestDistance = Infinity;
    lists.forEach((list) => {
        const column = list.parentElement.getBoundingClientRect();
        const distance = Math.hypot(
            Math.max(column.left - x, 0, x - column.right),
            Math.max(column.top - y, 0, y - column.bottom),
        );
        if (distance < shortestDistance) {
            shortestDistance = distance;
            nearest = list;
        }
    });
    return nearest;
}

function markTarget(lists, target) {
    lists.forEach((list) => list.parentElement.classList.toggle('is-drag-target', list === target));
}

/** Moves the gap to the place in the list where the copy's top edge is, if it is not there yet. */
function placeGap(gap, list, lists, copyTop) {
    const others = Array.from(list.children).filter((child) => child !== gap);
    // offsetTop is a card's settled place; a card that is still sliding does not disturb it.
    const listTop = list.getBoundingClientRect().top - list.offsetTop;
    const cardBelow = gap.parentElement === list ? gap.nextElementSibling : null;
    const gapHeight = cardBelow === null ? 0 : cardBelow.offsetTop - gap.offsetTop;
    const middles = others.map((other) => {
        const isBelowGap = cardBelow !== null && other.offsetTop > gap.offsetTop;
        return listTop + other.offsetTop + other.offsetHeight / 2 - (isBelowGap ? gapHeight : 0);
    });

    const nextCard = others[slotFor(copyTop, middles)] ?? null;
    if (gap.parentElement !== list || gap.nextElementSibling !== nextCard) {
        slideCards(lists, () => list.insertBefore(gap, nextCard));
    }
}

/**
 * Which place a card with this top edge gets: before the first card whose
 * middle is below it. The middles are measured as if the gap were closed,
 * so a card changes places after half its height, in both directions.
 */
export function slotFor(copyTop, middles) {
    const slot = middles.findIndex((middle) => copyTop < middle);
    return slot === -1 ? middles.length : slot;
}

/** Pixels per second the page scrolls: 0 in the middle, up to full speed at the edges; negative is up. */
export function scrollSpeed(y, windowHeight) {
    const nearTop = Math.min(Math.max((EDGE_PIXELS - y) / EDGE_PIXELS, 0), 1);
    const nearBottom = Math.min(Math.max((y - windowHeight + EDGE_PIXELS) / EDGE_PIXELS, 0), 1);
    return (nearBottom - nearTop) * SCROLL_SPEED;
}

/********************************************
 * DRAG CARDS SCRIPT: CARDS SLIDE, NOT JUMP *
 ********************************************/

/**
 * Runs a change that moves cards, and lets every moved card slide from its
 * old place to its new one.
 */
export function slideCards(lists, change) {
    const cards = lists.flatMap((list) => Array.from(list.children));
    const oldPlaces = cards.map((card) => card.getBoundingClientRect());
    change();
    cards.forEach((card) => card.getAnimations().forEach((animation) => animation.cancel()));
    const newPlaces = cards.map((card) => card.getBoundingClientRect());
    cards.forEach((card, index) => {
        const moveX = oldPlaces[index].left - newPlaces[index].left;
        const moveY = oldPlaces[index].top - newPlaces[index].top;
        // The gap itself does not slide: it always shows the exact place.
        if ((moveX !== 0 || moveY !== 0) && !card.classList.contains('is-drag-gap')) {
            card.animate(
                [{transform: 'translate(' + moveX + 'px, ' + moveY + 'px)'}, {transform: 'none'}],
                {duration: slideDuration(), easing: 'ease-out'},
            );
        }
    });
}

/** No sliding for people who asked their device for less movement. */
function slideDuration() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : SLIDE_MILLISECONDS;
}
