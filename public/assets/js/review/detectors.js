/**
 * The game review's pattern detectors, for the browser's analysis worker
 * (Tutor-3, A122, A138, A139).
 *
 * The same rules as src/Domain/Review/Detectors.php, so the worker can find
 * candidates quickly; the server checks every claim again before it writes
 * a comment (K1). Both are tested on tests/Review/fixtures/patterns.json.
 *
 *   hanging piece: attacked, and either not defended or attacked by a cheaper piece;
 *   fork:   one piece attacks two or more targets, each the king, undefended,
 *           or worth more than the attacker; the forking piece is not hanging itself;
 *   pin:    a bishop, rook or queen attacks a piece in front of the king or of a
 *           more valuable piece;
 *   skewer: the same line, with the more valuable piece (or the king) in front.
 * Mate and mate threats come from the engine (garbochess-engine.js).
 *
 * The board here is a list of 64 FEN letters ("" = empty), a1 = 0 ... h8 = 63.
 * Plain script: loaded with importScripts() in the worker, and by the tests.
 */

"use strict";

const PIECE_VALUES = { p: 1, n: 3, b: 3, r: 5, q: 9, k: 0 };
const KING_WEIGHT = 100;
const KNIGHT_STEPS = [[1, 2], [2, 1], [2, -1], [1, -2], [-1, -2], [-2, -1], [-2, 1], [-1, 2]];
const KING_STEPS = [[1, 0], [1, 1], [0, 1], [-1, 1], [-1, 0], [-1, -1], [0, -1], [1, -1]];
const STRAIGHT = [[1, 0], [-1, 0], [0, 1], [0, -1]];
const DIAGONAL = [[1, 1], [1, -1], [-1, 1], [-1, -1]];

// --- The board ---

/** The board and side to move of a FEN: { board: [64 letters], side: "w"|"b", enPassant: square|null }. */
function boardFromFen(fen) {
    const fields = fen.trim().split(/\s+/);
    const board = new Array(64).fill("");
    const ranks = fields[0].split("/");
    for (let rankIndex = 0; rankIndex < 8; rankIndex++) {
        let file = 0;
        for (const letter of ranks[rankIndex]) {
            if (letter >= "1" && letter <= "8") {
                file += Number(letter);
            } else {
                board[(7 - rankIndex) * 8 + file] = letter;
                file++;
            }
        }
    }
    const enPassant = fields[3] && fields[3] !== "-" ? squareNumber(fields[3]) : null;
    return { board: board, side: fields[1] || "w", enPassant: enPassant };
}

function squareNumber(name) {
    return (name.charCodeAt(0) - 97) + 8 * (Number(name[1]) - 1);
}

function colourOf(piece) {
    return piece === piece.toUpperCase() ? "w" : "b";
}

function opposite(colour) {
    return colour === "w" ? "b" : "w";
}

function squareAt(file, rank) {
    return file < 0 || file > 7 || rank < 0 || rank > 7 ? null : rank * 8 + file;
}

/** The board after a move given as UCI text ("e2e4", "e7e8q"); the move is assumed legal. */
function boardAfterMove(position, uci) {
    const board = position.board.slice();
    const from = squareNumber(uci.slice(0, 2));
    const to = squareNumber(uci.slice(2, 4));
    const piece = board[from];
    const kind = piece.toLowerCase();
    const isWhite = colourOf(piece) === "w";
    // En passant: the pawn taken stands beside the square moved to.
    if (kind === "p" && to === position.enPassant && board[to] === "") {
        board[to + (isWhite ? -8 : 8)] = "";
    }
    // Castling: the rook jumps over the king.
    if (kind === "k" && Math.abs(to - from) === 2) {
        const rookFrom = to > from ? from + 3 : from - 4;
        const rookTo = to > from ? from + 1 : from - 1;
        board[rookTo] = board[rookFrom];
        board[rookFrom] = "";
    }
    board[from] = "";
    board[to] = uci.length > 4 ? (isWhite ? uci[4].toUpperCase() : uci[4]) : piece;
    return { board: board, side: opposite(position.side), enPassant: null };
}

// --- Attacks ---

function firstPieceOnLine(board, file, rank, fileStep, rankStep) {
    let currentFile = file + fileStep;
    let currentRank = rank + rankStep;
    let square;
    while ((square = squareAt(currentFile, currentRank)) !== null) {
        if (board[square] !== "") {
            return square;
        }
        currentFile += fileStep;
        currentRank += rankStep;
    }
    return null;
}

/** The squares of the colour's pieces that attack the square. */
function attackersOf(board, square, colour) {
    const isWhite = colour === "w";
    const file = square % 8;
    const rank = Math.floor(square / 8);
    const found = [];
    for (const fileStep of [-1, 1]) {
        const from = squareAt(file + fileStep, isWhite ? rank - 1 : rank + 1);
        if (from !== null && board[from] === (isWhite ? "P" : "p")) {
            found.push(from);
        }
    }
    for (const [steps, kind] of [[KNIGHT_STEPS, "n"], [KING_STEPS, "k"]]) {
        for (const [fileStep, rankStep] of steps) {
            const from = squareAt(file + fileStep, rank + rankStep);
            if (from !== null && board[from] === (isWhite ? kind.toUpperCase() : kind)) {
                found.push(from);
            }
        }
    }
    for (const [directions, kinds] of [[STRAIGHT, ["r", "q"]], [DIAGONAL, ["b", "q"]]]) {
        for (const [fileStep, rankStep] of directions) {
            const from = firstPieceOnLine(board, file, rank, fileStep, rankStep);
            if (from !== null && colourOf(board[from]) === colour && kinds.includes(board[from].toLowerCase())) {
                found.push(from);
            }
        }
    }
    return found;
}

/** The squares the piece on the square attacks. */
function squaresAttackedBy(board, square) {
    const piece = board[square];
    const kind = piece.toLowerCase();
    const file = square % 8;
    const rank = Math.floor(square / 8);
    const squares = [];
    if (kind === "p") {
        const forward = colourOf(piece) === "w" ? 1 : -1;
        for (const fileStep of [-1, 1]) {
            const to = squareAt(file + fileStep, rank + forward);
            if (to !== null) {
                squares.push(to);
            }
        }
        return squares;
    }
    if (kind === "n" || kind === "k") {
        for (const [fileStep, rankStep] of (kind === "n" ? KNIGHT_STEPS : KING_STEPS)) {
            const to = squareAt(file + fileStep, rank + rankStep);
            if (to !== null) {
                squares.push(to);
            }
        }
        return squares;
    }
    const directions = kind === "b" ? DIAGONAL : kind === "r" ? STRAIGHT : STRAIGHT.concat(DIAGONAL);
    for (const [fileStep, rankStep] of directions) {
        let currentFile = file + fileStep;
        let currentRank = rank + rankStep;
        let to;
        while ((to = squareAt(currentFile, currentRank)) !== null) {
            squares.push(to);
            if (board[to] !== "") {
                break;
            }
            currentFile += fileStep;
            currentRank += rankStep;
        }
    }
    return squares;
}

// --- The patterns ---

function isHanging(board, square) {
    const piece = board[square];
    if (piece === "" || piece.toLowerCase() === "k") {
        return false;
    }
    const owner = colourOf(piece);
    const attackers = attackersOf(board, square, opposite(owner));
    if (attackers.length === 0) {
        return false;
    }
    if (attackersOf(board, square, owner).length === 0) {
        return true;
    }
    return attackers.some((from) => PIECE_VALUES[board[from].toLowerCase()] < PIECE_VALUES[piece.toLowerCase()]);
}

/** The squares of the colour's hanging pieces. */
function hangingPieces(board, colour) {
    const squares = [];
    for (let square = 0; square < 64; square++) {
        if (board[square] !== "" && colourOf(board[square]) === colour && isHanging(board, square)) {
            squares.push(square);
        }
    }
    return squares;
}

function forkTargets(board, square) {
    const piece = board[square];
    if (piece === "" || isHanging(board, square)) {
        return [];
    }
    const owner = colourOf(piece);
    const ownValue = PIECE_VALUES[piece.toLowerCase()];
    const targets = squaresAttackedBy(board, square).filter((target) => {
        const victim = board[target];
        if (victim === "" || colourOf(victim) === owner) {
            return false;
        }
        const isKing = victim.toLowerCase() === "k";
        const isUndefended = attackersOf(board, target, opposite(owner)).length === 0;
        return isKing || isUndefended || PIECE_VALUES[victim.toLowerCase()] > ownValue;
    });
    return targets.length >= 2 ? targets : [];
}

function weight(piece) {
    return piece.toLowerCase() === "k" ? KING_WEIGHT : PIECE_VALUES[piece.toLowerCase()];
}

/** "pin" and "skewer" kinds found by the sliding piece on the square. */
function lineKinds(board, square) {
    const piece = board[square];
    const kind = piece.toLowerCase();
    const directions = kind === "b" ? DIAGONAL : kind === "r" ? STRAIGHT : kind === "q" ? STRAIGHT.concat(DIAGONAL) : [];
    const owner = colourOf(piece);
    const kinds = [];
    for (const [fileStep, rankStep] of directions) {
        const front = firstPieceOnLine(board, square % 8, Math.floor(square / 8), fileStep, rankStep);
        if (front === null || colourOf(board[front]) === owner) {
            continue;
        }
        const back = firstPieceOnLine(board, front % 8, Math.floor(front / 8), fileStep, rankStep);
        if (back === null || colourOf(board[back]) === owner) {
            continue;
        }
        const frontWeight = weight(board[front]);
        const backWeight = weight(board[back]);
        const backMatters = backWeight > PIECE_VALUES[kind] || attackersOf(board, back, opposite(owner)).length === 0;
        if (backWeight > frontWeight && backMatters) {
            kinds.push("pin");
        } else if (frontWeight > backWeight && frontWeight > PIECE_VALUES[kind]) {
            kinds.push("skewer");
        }
    }
    return kinds;
}

/**
 * The pattern kinds a move shows: "fork", "pin", "skewer", "wins_hanging".
 * (Mate is added by the worker from the engine's score.)
 */
function patternKindsOf(fen, uci) {
    const position = boardFromFen(fen);
    const to = squareNumber(uci.slice(2, 4));
    const takesHanging = position.board[to] !== "" && isHanging(position.board, to);
    const after = boardAfterMove(position, uci).board;
    const kinds = [];
    if (forkTargets(after, to).length > 0) {
        kinds.push("fork");
    }
    for (const kind of lineKinds(after, to)) {
        if (!kinds.includes(kind)) {
            kinds.push(kind);
        }
    }
    if (takesHanging) {
        kinds.push("wins_hanging");
    }
    return kinds;
}

/** True when the side to move has a hanging piece (a threat by the opponent's last move). */
function sideToMoveHasHangingPiece(fen) {
    const position = boardFromFen(fen);
    return hangingPieces(position.board, position.side).length > 0;
}
