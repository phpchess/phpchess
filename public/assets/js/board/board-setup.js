/****************************
 * ONE BOARD FOR EVERY PAGE *
 ****************************/

/**
 * One board for every page: playing, replaying, puzzles, the study
 * board, the strength test and the piece trainer all start their board here,
 * so it looks and behaves the same everywhere; only the tools around it differ.
 *
 * The board is cm-chessboard (assets/vendor/cm-chessboard, MIT licence),
 * always with the same look and the same three extensions:
 *   Markers          the squares of the last move, hints and the moving piece's targets;
 *   Arrows           ideas drawn on the board (tutor, review, study);
 *   PromotionDialog  the piece choice when a pawn reaches the last rank.
 *
 * Use:
 *   import {createBoard} from '../board/board-setup.js';
 *   const board = createBoard(element, {position: fen, orientation: 'b', basePath});
 *
 * Loaded in many places, among them account/strength-test.js,
 * board/game-page.js and learn/piece-trainer.js.
 */

import {Chessboard, COLOR} from '../../vendor/cm-chessboard/src/Chessboard.js';
import {Markers} from '../../vendor/cm-chessboard/src/extensions/markers/Markers.js';
import {Arrows} from '../../vendor/cm-chessboard/src/extensions/arrows/Arrows.js';
import {PromotionDialog} from '../../vendor/cm-chessboard/src/extensions/promotion-dialog/PromotionDialog.js';

/** How long a piece takes to move across the board, in milliseconds. */
const ANIMATION_MILLISECONDS = 200;

/************************************
 * BOARD SETUP SCRIPT: CREATE BOARD *
 ************************************/

/**
 * Makes a board in the element.
 *
 * options:
 *   position     a FEN, or "start"
 *   orientation  'w' (White at the bottom, the default) or 'b'
 *   basePath     the start of the site's addresses, for the piece pictures
 */
export function createBoard(element, options) {
    const board = new Chessboard(element, {
        position: options.position,
        orientation: options.orientation === 'b' ? COLOR.black : COLOR.white,
        assetsUrl: options.basePath + '/assets/vendor/cm-chessboard/assets/',
        style: {cssClass: 'phpchess', showCoordinates: true, animationDuration: ANIMATION_MILLISECONDS},
        extensions: [
            {class: Markers, props: {autoMarkers: null}},
            {class: Arrows},
            {class: PromotionDialog},
        ],
    });
    keepDraggingWithinTheSecurityPolicy(board);

    return board;
}

/****************************************************************
 * BOARD SETUP SCRIPT: DRAGGING UNDER THE SITE'S SECURITY RULES *
 ****************************************************************/

/**
 * cm-chessboard moves the dragged piece by writing a "style" attribute,
 * which the site's Content-Security-Policy (style-src 'self') blocks.
 * Setting the same values through element.style is allowed, so this
 * replaces that one method of the board's move input; the rest of the
 * vendored library stays unchanged. The fixed parts (pointer-events,
 * position) are in play.css under .cm-chessboard-draggable-piece.
 */
function keepDraggingWithinTheSecurityPolicy(chessboard) {
    const moveInput = chessboard.view.visualMoveInput;
    moveInput.moveDraggablePiece = function (x, y) {
        const halfSquare = this.view.squareHeight / 2;
        this.draggablePiece.style.left = (x - halfSquare) + 'px';
        this.draggablePiece.style.top = (y - halfSquare) + 'px';
    };
}
