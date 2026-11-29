/**
 * The facts above every board (Play-10, A144): whose turn it is and the
 * material difference.
 *
 *   material: each side's pieces added up (pawn 1, knight 3, bishop 3,
 *             rook 5, queen 9); the side ahead shows "+N", the other "−N",
 *             both empty when equal;
 *   turn:     an arrow in the theme colour by the clock: left of it for
 *             White, right of it for Black.
 *
 * The page marks the places with data attributes inside one container:
 *   [data-material="w"], [data-material="b"]  the material text
 *   [data-turn="w"], [data-turn="b"]          the arrows (hidden when it is not that side's turn)
 * and calls showPositionFacts(container, fen) whenever the board changes.
 * Plain ES module, no library: the FEN is read here.
 */

const VALUES = { p: 1, n: 3, b: 3, r: 5, q: 9, k: 0 };

/** Each side's material in a FEN: { w: number, b: number }. */
export function materialOf(fen) {
    const totals = { w: 0, b: 0 };
    for (const letter of fen.split(' ')[0]) {
        const kind = letter.toLowerCase();
        if (kind in VALUES) {
            totals[letter === kind ? 'b' : 'w'] += VALUES[kind];
        }
    }
    return totals;
}

/** Shows the material difference and the turn arrow for the position. */
export function showPositionFacts(container, fen) {
    if (!container || typeof fen !== 'string' || fen === '') {
        return;
    }
    const totals = materialOf(fen);
    const difference = totals.w - totals.b;
    for (const element of container.querySelectorAll('[data-material]')) {
        const ownDifference = element.dataset.material === 'w' ? difference : -difference;
        element.textContent = ownDifference > 0 ? '+' + ownDifference : ownDifference < 0 ? '−' + (-ownDifference) : '';
    }
    const sideToMove = fen.split(' ')[1] === 'b' ? 'b' : 'w';
    for (const arrow of container.querySelectorAll('[data-turn]')) {
        arrow.hidden = arrow.dataset.turn !== sideToMove;
    }
}
