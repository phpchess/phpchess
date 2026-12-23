/************************************
 * A PLAYER'S MOVE ON A CHESS BOARD *
 ************************************/

/**
 * A player's move on a chess board: the steps every page shares when a
 * piece is dragged or two squares are tapped. The page decides what the move
 * means (send it to the server, check it against a puzzle, try it out).
 *
 * chess.js knows the rules; the board (cm-chessboard) only reports what the
 * player does with the pieces.
 *
 * Use:
 *   import {handleMoveInput} from '../board/move-input.js';
 *   board.enableMoveInput((event) => handleMoveInput(event, board, game, (uci) => ...));
 *
 * Loaded by account/strength-test.js, board/game-page.js and learn/puzzles.js.
 */

import {COLOR, INPUT_EVENT_TYPE} from '../../vendor/cm-chessboard/src/Chessboard.js';
import {PROMOTION_DIALOG_RESULT_TYPE} from '../../vendor/cm-chessboard/src/extensions/promotion-dialog/PromotionDialog.js';

/****************************************
 * MOVE INPUT SCRIPT: HANDLE MOVE INPUT *
 ****************************************/

/**
 * Answers one event of the board: marks where the piece may go, refuses an
 * illegal move, and asks for the new piece when a pawn reaches the last rank.
 * A legal move goes to onMove as UCI text ("e2e4", "e7e8q"); the game itself
 * is not changed here. Returns what the board wants to know: may the piece
 * be picked up, may it land there.
 */
export function handleMoveInput(event, board, game, onMove) {
    switch (event.type) {
        case INPUT_EVENT_TYPE.moveInputStarted: {
            const moves = game.moves({square: event.squareFrom, verbose: true});
            board.removeMarkers();
            board.addLegalMovesMarkers(moves);
            return moves.length > 0;
        }
        case INPUT_EVENT_TYPE.validateMoveInput: {
            board.removeMarkers();
            const candidates = game.moves({square: event.squareFrom, verbose: true}).filter((move) => move.to === event.squareTo);
            if (candidates.length === 0) {
                return false;
            }
            if (candidates[0].promotion) {
                askForPromotion(event, board, game, onMove);
                return true;
            }
            onMove(event.squareFrom + event.squareTo);
            return true;
        }
        case INPUT_EVENT_TYPE.moveInputCanceled:
            board.removeMarkers();
            return true;
        default:
            return true;
    }
}

/** Shows the piece choice; closing it without a choice puts the pawn back. */
function askForPromotion(event, board, game, onMove) {
    board.showPromotionDialog(event.squareTo, game.turn() === 'w' ? COLOR.white : COLOR.black, (result) => {
        if (result.type !== PROMOTION_DIALOG_RESULT_TYPE.pieceSelected) {
            board.setPosition(game.fen(), true);
            return;
        }
        onMove(event.squareFrom + event.squareTo + result.piece.charAt(1));
    });
}

/**********************************
 * MOVE INPUT SCRIPT: UCI TO MOVE *
 **********************************/

/** "e7e8q" → {from: 'e7', to: 'e8', promotion: 'q'} for chess.js. */
export function uciToMove(uci) {
    const move = {from: uci.substring(0, 2), to: uci.substring(2, 4)};
    if (uci.length > 4) {
        move.promotion = uci.charAt(4);
    }
    return move;
}
