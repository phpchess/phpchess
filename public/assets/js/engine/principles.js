/***************************************
 * THE PRINCIPLES THE TUTOR ASKS ABOUT *
 ***************************************/

/**
 * The principles the tutor asks about.
 *
 * Each chapter band adds principles to the ones before. A principle
 * is asked about only where a simple check proves that it explains the
 * better move: every check below compares the best move with the
 * move the student played and answers yes only when the board shows it.
 * Principles without a check (outposts, Lucena, ...) are left out until
 * their lessons come.
 *
 * Plain script, no modules: tutor.worker.js loads it with importScripts,
 * the game page as a classic script, the tests in Node. It needs
 * review/detectors.js (boardFromFen, boardAfterMove, hangingPieces,
 * patternKindsOf, attackersOf, squaresAttackedBy, PIECE_VALUES).
 *
 * A check answers null (no) or { drawings, values }:
 *   drawings: what to show on the board, each one of
 *       { type: "arrow", from: "e2", to: "e4", kind: "good" | "threat" | "idea" | "alternative" }
 *       { type: "ring", square: "f3", kind: "good" | "threat" | "note" }
 *       { type: "area", squares: ["a1", ...] }   (the pawn's square, shaded)
 *   values: names for the text ({square}, {piece}, ...).
 *
 * Loaded by engine/tutor-opponent.js, engine/tutor.worker.js,
 * src/Http/Web/Play/GameController.php and templates/play/game.php.
 */

/************************************************************************
 * PRINCIPLES SCRIPT: WHICH PRINCIPLES EACH BAND OF CHAPTERS ASKS ABOUT *
 ************************************************************************/

/** Bands: from this chapter on, these principles join the ones before. */
const PRINCIPLE_BANDS = [
    { fromChapter: 1, principles: ["protect", "threat", "king_centre", "king_supports", "square_rule", "race", "make_passer", "opposition", "activate"] },
    { fromChapter: 7, principles: ["tactic", "develop", "castle", "queen_early"] },
    { fromChapter: 11, principles: ["trade_ahead", "open_file"] },
    { fromChapter: 18, principles: ["rook_behind"] },
];

/** The principles of a chapter: its band's and all the bands before. */
function principlesForChapter(chapter) {
    const found = [];
    for (const band of PRINCIPLE_BANDS) {
        if (chapter >= band.fromChapter) {
            found.push(...band.principles);
        }
    }
    return found;
}

/******************************************
 * PRINCIPLES SCRIPT: WHEN THE TUTOR ASKS *
 ******************************************/

/** A move this much worse than the best one is a clear swing (1.5 pawns). */
const QUESTION_LEAST_LOSS = 150;
/** The best move must be the only good one: the next best this much behind (0.5 pawns). */
const QUESTION_ONLY_GOOD_GAP = 50;

/**
 * True when the student's move is worth a question: the best move was
 * clearly better than the move played, and no other move came close to
 * the best one. scores: the student's position, best first (scoreAllMoves).
 */
function isQuestionMoment(scores, playedMove) {
    if (scores.length < 2) {
        return false;
    }
    const best = scores[0];
    const played = scores.find((scored) => scored.move === playedMove);
    if (!played || played.move === best.move) {
        return false;
    }
    const bestValue = tutorValue(best);
    const clearSwing = bestValue - tutorValue(played) >= QUESTION_LEAST_LOSS;
    const onlyGood = bestValue - tutorValue(scores[1]) >= QUESTION_ONLY_GOOD_GAP || scores[1].move === playedMove;
    return clearSwing && onlyGood;
}

/******************************************
 * PRINCIPLES SCRIPT: SMALL BOARD HELPERS *
 ******************************************/

function squareName(square) {
    return "abcdefgh"[square % 8] + (Math.floor(square / 8) + 1);
}

function fileOf(square) {
    return square % 8;
}

function rankOf(square) {
    return Math.floor(square / 8);
}

/** King steps between two squares. */
function kingDistance(a, b) {
    return Math.max(Math.abs(fileOf(a) - fileOf(b)), Math.abs(rankOf(a) - rankOf(b)));
}

/** King steps to the nearest of the four centre squares. */
function centreDistance(square) {
    return Math.min(...[27, 28, 35, 36].map((centre) => kingDistance(square, centre)));
}

function findPieces(board, letter) {
    const squares = [];
    for (let square = 0; square < 64; square++) {
        if (board[square] === letter) {
            squares.push(square);
        }
    }
    return squares;
}

function pieceLetter(kind, colour) {
    return colour === "w" ? kind.toUpperCase() : kind;
}

/** True when no enemy pawn can stop or take this pawn on its way (a passed pawn). */
function isPassedPawn(board, square) {
    const colour = colourOf(board[square]);
    const step = colour === "w" ? 1 : -1;
    const enemyPawn = pieceLetter("p", opposite(colour));
    for (let rank = rankOf(square) + step; rank >= 0 && rank <= 7; rank += step) {
        for (let file = fileOf(square) - 1; file <= fileOf(square) + 1; file++) {
            const ahead = squareAt(file, rank);
            if (ahead !== null && board[ahead] === enemyPawn) {
                return false;
            }
        }
    }
    return true;
}

function passedPawns(board, colour) {
    return findPieces(board, pieceLetter("p", colour)).filter((square) => isPassedPawn(board, square));
}

/** Material of a colour in pawns (detectors' PIECE_VALUES). */
function materialOf(board, colour) {
    let total = 0;
    for (const piece of board) {
        if (piece !== "" && colourOf(piece) === colour) {
            total += PIECE_VALUES[piece.toLowerCase()];
        }
    }
    return total;
}

/** True when only kings and pawns are left, or a few pieces (an ending). */
function isEndingBoard(board) {
    let pieces = 0;
    for (const piece of board) {
        if (piece !== "" && !"pPkK".includes(piece)) {
            pieces++;
        }
    }
    return pieces <= 4;
}

/** The squares a pawn's king must reach to catch it (the rule of the square). */
function pawnSquare(pawn, colour) {
    const promotionRank = colour === "w" ? 7 : 0;
    const size = Math.abs(promotionRank - rankOf(pawn));
    const squares = [];
    for (let rank = Math.min(rankOf(pawn), promotionRank); rank <= Math.max(rankOf(pawn), promotionRank); rank++) {
        for (let file = fileOf(pawn) - size; file <= fileOf(pawn) + size; file++) {
            const square = squareAt(file, rank);
            if (square !== null) {
                squares.push(square);
            }
        }
    }
    return squares;
}

/** True when the king, with the move or not, catches the pawn by the rule of the square. */
function kingCatchesPawn(king, pawn, pawnColour, kingToMove) {
    const promotion = squareAt(fileOf(pawn), pawnColour === "w" ? 7 : 0);
    let pawnSteps = Math.abs(rankOf(promotion) - rankOf(pawn));
    if (rankOf(pawn) === (pawnColour === "w" ? 1 : 6)) {
        pawnSteps--;   // the first move may be two squares
    }
    return kingDistance(king, promotion) - (kingToMove ? 1 : 0) <= pawnSteps;
}

function moveFrom(uci) {
    return squareNumber(uci.slice(0, 2));
}

function moveTo(uci) {
    return squareNumber(uci.slice(2, 4));
}

function arrowOf(uci, kind) {
    return { type: "arrow", from: uci.slice(0, 2), to: uci.slice(2, 4), kind: kind };
}

/****************************************************
 * PRINCIPLES SCRIPT: THE CHECKS, ONE PER PRINCIPLE *
 ****************************************************/

//
// ctx: { board, side, best, played, afterBest, afterPlayed, ply }
//   board: the student's position before the move (64 letters), side: the student's colour,
//   best / played: UCI moves, afterBest / afterPlayed: boards after them.

const PRINCIPLE_CHECKS = {
    // S: the move played leaves a piece loose that the best move keeps safe.
    protect(ctx) {
        const looseAfterPlayed = hangingPieces(ctx.afterPlayed, ctx.side);
        const looseAfterBest = hangingPieces(ctx.afterBest, ctx.side);
        const newlyLoose = looseAfterPlayed.filter((square) => !looseAfterBest.includes(square));
        if (newlyLoose.length === 0) {
            return null;
        }
        const square = newlyLoose[0];
        const attackers = attackersOf(ctx.afterPlayed, square, opposite(ctx.side));
        const drawings = [{ type: "ring", square: squareName(square), kind: "threat" }];
        if (attackers.length > 0) {
            drawings.push({ type: "arrow", from: squareName(attackers[0]), to: squareName(square), kind: "threat" });
        }
        drawings.push(arrowOf(ctx.best, "good"));
        return { drawings: drawings, values: { square: squareName(square) } };
    },

    // T: a piece was already attacked; the best move saves it, the move played does not.
    threat(ctx) {
        const looseAfterPlayed = hangingPieces(ctx.afterPlayed, ctx.side);
        const looseAfterBest = hangingPieces(ctx.afterBest, ctx.side);
        // Where the attacked piece stands after the best move (it may have stepped away).
        const placeAfterBest = (square) => (moveFrom(ctx.best) === square ? moveTo(ctx.best) : square);
        const saved = hangingPieces(ctx.board, ctx.side).filter(
            (square) => looseAfterPlayed.includes(square) && !looseAfterBest.includes(placeAfterBest(square)),
        );
        if (saved.length === 0) {
            return null;
        }
        const square = saved[0];
        const attackers = attackersOf(ctx.board, square, opposite(ctx.side));
        const drawings = [{ type: "ring", square: squareName(square), kind: "threat" }, arrowOf(ctx.best, "good")];
        if (attackers.length > 0) {
            drawings.unshift({ type: "arrow", from: squareName(attackers[0]), to: squareName(square), kind: "threat" });
        }
        return { drawings: drawings, values: { square: squareName(square) } };
    },

    // O: the best move makes a fork, pin or skewer.
    tactic(ctx) {
        const kinds = patternKindsOf(ctx.fen, ctx.best).filter((kind) => ["fork", "pin", "skewer"].includes(kind));
        if (kinds.length === 0) {
            return null;
        }
        return { drawings: [arrowOf(ctx.best, "good")], values: { theme: kinds[0] } };
    },

    // Endings: the king walks to the centre.
    king_centre(ctx) {
        if (!isEndingBoard(ctx.board) || ctx.board[moveFrom(ctx.best)].toLowerCase() !== "k") {
            return null;
        }
        const from = moveFrom(ctx.best);
        const bestCloser = centreDistance(moveTo(ctx.best)) < centreDistance(from);
        const playedKing = ctx.board[moveFrom(ctx.played)].toLowerCase() === "k";
        const playedCloser = playedKing && centreDistance(moveTo(ctx.played)) < centreDistance(moveFrom(ctx.played));
        if (!bestCloser || playedCloser) {
            return null;
        }
        const centre = [27, 28, 35, 36].map((square) => ({ type: "ring", square: squareName(square), kind: "note" }));
        return { drawings: [...centre, arrowOf(ctx.best, "good")], values: {} };
    },

    // The king walks up to its own passed pawn to escort it.
    king_supports(ctx) {
        if (ctx.board[moveFrom(ctx.best)].toLowerCase() !== "k") {
            return null;
        }
        const pawns = passedPawns(ctx.board, ctx.side);
        if (pawns.length === 0) {
            return null;
        }
        const pawn = pawns[0];
        const closer = kingDistance(moveTo(ctx.best), pawn) < kingDistance(moveFrom(ctx.best), pawn);
        const playedKing = ctx.board[moveFrom(ctx.played)].toLowerCase() === "k";
        if (!closer || (playedKing && kingDistance(moveTo(ctx.played), pawn) < kingDistance(moveFrom(ctx.played), pawn))) {
            return null;
        }
        return { drawings: [{ type: "ring", square: squareName(pawn), kind: "good" }, arrowOf(ctx.best, "good")], values: { square: squareName(pawn) } };
    },

    // The rule of the square: the best move keeps the king inside the square of the enemy's passed pawn.
    square_rule(ctx) {
        const enemy = opposite(ctx.side);
        const king = pieceLetter("k", ctx.side);
        for (const pawn of passedPawns(ctx.board, enemy)) {
            const kingAfterBest = findPieces(ctx.afterBest, king)[0];
            const kingAfterPlayed = findPieces(ctx.afterPlayed, king)[0];
            if (kingAfterBest === undefined || kingAfterPlayed === undefined || ctx.afterPlayed[pawn] !== pieceLetter("p", enemy)) {
                continue;
            }
            // After the student's move the enemy is to move: the king must catch it without the move.
            if (kingCatchesPawn(kingAfterBest, pawn, enemy, false) && !kingCatchesPawn(kingAfterPlayed, pawn, enemy, false)) {
                return {
                    drawings: [{ type: "area", squares: pawnSquare(pawn, enemy).map(squareName) }, { type: "ring", square: squareName(pawn), kind: "threat" }, arrowOf(ctx.best, "good")],
                    values: { square: squareName(pawn) },
                };
            }
        }
        return null;
    },

    // Win the race: push the own passed pawn.
    race(ctx) {
        const from = moveFrom(ctx.best);
        if (ctx.board[from].toLowerCase() !== "p" || !isPassedPawn(ctx.board, from)) {
            return null;
        }
        if (ctx.board[moveFrom(ctx.played)].toLowerCase() === "p" && isPassedPawn(ctx.board, moveFrom(ctx.played))) {
            return null;
        }
        const promotion = squareAt(fileOf(from), ctx.side === "w" ? 7 : 0);
        return { drawings: [arrowOf(ctx.best, "good"), { type: "arrow", from: squareName(moveTo(ctx.best)), to: squareName(promotion), kind: "idea" }], values: { square: squareName(from) } };
    },

    // Make a passed pawn: the best move creates one, the move played does not.
    make_passer(ctx) {
        if (ctx.board[moveFrom(ctx.best)].toLowerCase() !== "p") {
            return null;
        }
        const before = passedPawns(ctx.board, ctx.side).length;
        if (passedPawns(ctx.afterBest, ctx.side).length <= before || passedPawns(ctx.afterPlayed, ctx.side).length > before) {
            return null;
        }
        const made = passedPawns(ctx.afterBest, ctx.side).find((square) => !passedPawns(ctx.board, ctx.side).includes(square));
        return { drawings: [arrowOf(ctx.best, "good"), { type: "ring", square: squareName(made), kind: "good" }], values: { square: squareName(made) } };
    },

    // Opposition: after the best move the kings face each other with one square between.
    opposition(ctx) {
        const ownKing = pieceLetter("k", ctx.side);
        const enemyKing = findPieces(ctx.board, pieceLetter("k", opposite(ctx.side)))[0];
        if (enemyKing === undefined || ctx.board[moveFrom(ctx.best)] !== ownKing || !isEndingBoard(ctx.board)) {
            return null;
        }
        const facing = (king) => (fileOf(king) === fileOf(enemyKing) || rankOf(king) === rankOf(enemyKing)) && kingDistance(king, enemyKing) === 2;
        const playedKing = findPieces(ctx.afterPlayed, ownKing)[0];
        if (!facing(moveTo(ctx.best)) || facing(playedKing)) {
            return null;
        }
        return { drawings: [arrowOf(ctx.best, "good"), { type: "ring", square: squareName(enemyKing), kind: "note" }], values: {} };
    },

    // Activate the piece: the best move gives a piece (knight to queen) many more squares.
    activate(ctx) {
        const from = moveFrom(ctx.best);
        if (!"nbrq".includes(ctx.board[from].toLowerCase()) || ctx.board[moveTo(ctx.best)] !== "") {
            return null;
        }
        const gain = squaresAttackedBy(ctx.afterBest, moveTo(ctx.best)).length - squaresAttackedBy(ctx.board, from).length;
        const playedFrom = moveFrom(ctx.played);
        const playedGain = "nbrq".includes(ctx.board[playedFrom].toLowerCase())
            ? squaresAttackedBy(ctx.afterPlayed, moveTo(ctx.played)).length - squaresAttackedBy(ctx.board, playedFrom).length
            : 0;
        if (gain < 3 || playedGain >= gain - 1) {
            return null;
        }
        return { drawings: [arrowOf(ctx.best, "good")], values: { square: squareName(from) } };
    },

    // Opening: develop a knight or bishop from the back rank.
    develop(ctx) {
        if (ctx.ply > 24) {
            return null;
        }
        const backRank = ctx.side === "w" ? 0 : 7;
        const isDevelopment = (board, uci) => "nb".includes(board[moveFrom(uci)].toLowerCase()) && rankOf(moveFrom(uci)) === backRank;
        if (!isDevelopment(ctx.board, ctx.best) || isDevelopment(ctx.board, ctx.played) || ctx.board[moveTo(ctx.best)] !== "") {
            return null;
        }
        return { drawings: [arrowOf(ctx.best, "good")], values: { square: squareName(moveFrom(ctx.best)) } };
    },

    // Castle early: the best move castles.
    castle(ctx) {
        const isCastling = (uci) => ctx.board[moveFrom(uci)].toLowerCase() === "k" && Math.abs(moveTo(uci) - moveFrom(uci)) === 2;
        if (!isCastling(ctx.best) || isCastling(ctx.played)) {
            return null;
        }
        return { drawings: [arrowOf(ctx.best, "good")], values: {} };
    },

    // The queen does not go out early: the move played took the queen out in the opening.
    queen_early(ctx) {
        if (ctx.ply > 16 || ctx.board[moveFrom(ctx.played)].toLowerCase() !== "q" || ctx.board[moveFrom(ctx.best)].toLowerCase() === "q") {
            return null;
        }
        return { drawings: [arrowOf(ctx.played, "threat"), arrowOf(ctx.best, "good")], values: {} };
    },

    // Trade when ahead: the best move trades equal pieces while the student is ahead.
    trade_ahead(ctx) {
        const lead = materialOf(ctx.board, ctx.side) - materialOf(ctx.board, opposite(ctx.side));
        const moved = ctx.board[moveFrom(ctx.best)];
        const taken = ctx.board[moveTo(ctx.best)];
        if (lead < 2 || taken === "" || moved.toLowerCase() === "p" || PIECE_VALUES[moved.toLowerCase()] !== PIECE_VALUES[taken.toLowerCase()]) {
            return null;
        }
        if (ctx.board[moveTo(ctx.played)] !== "") {
            return null;
        }
        return { drawings: [arrowOf(ctx.best, "good")], values: {} };
    },

    // Rooks on open files: the best move puts a rook on a file without pawns.
    open_file(ctx) {
        if (ctx.board[moveFrom(ctx.best)].toLowerCase() !== "r" || fileOf(moveFrom(ctx.best)) === fileOf(moveTo(ctx.best))) {
            return null;
        }
        const file = fileOf(moveTo(ctx.best));
        for (let rank = 0; rank < 8; rank++) {
            if (ctx.board[rank * 8 + file].toLowerCase() === "p") {
                return null;
            }
        }
        const line = [0, 7].map((rank) => squareName(rank * 8 + file));
        return { drawings: [arrowOf(ctx.best, "good"), { type: "arrow", from: line[0], to: line[1], kind: "idea" }], values: {} };
    },

    // The rook belongs behind the passed pawn.
    rook_behind(ctx) {
        if (ctx.board[moveFrom(ctx.best)].toLowerCase() !== "r") {
            return null;
        }
        const to = moveTo(ctx.best);
        const step = ctx.side === "w" ? 1 : -1;
        const pawn = passedPawns(ctx.board, ctx.side).find((square) => fileOf(square) === fileOf(to) && (rankOf(square) - rankOf(to)) * step > 0);
        if (pawn === undefined) {
            return null;
        }
        return { drawings: [arrowOf(ctx.best, "good"), { type: "ring", square: squareName(pawn), kind: "good" }], values: { square: squareName(pawn) } };
    },
};

/*************************************************************
 * PRINCIPLES SCRIPT: FINDING THE PRINCIPLE AND THE QUESTION *
 *************************************************************/

/**
 * The principle that explains why the best move was better than the move
 * played, or null when no check of the chapter proves one. The STOP checks
 * (protect, threat, tactic) go first, as in the checklist.
 * Answers { id, drawings, values }.
 */
function findPrinciple(fen, bestMove, playedMove, chapter, ply) {
    const position = boardFromFen(fen);
    const ctx = {
        fen: fen,
        board: position.board,
        side: position.side,
        best: bestMove,
        played: playedMove,
        afterBest: boardAfterMove(position, bestMove).board,
        afterPlayed: boardAfterMove(position, playedMove).board,
        ply: ply,
    };
    for (const id of principlesForChapter(chapter)) {
        const found = PRINCIPLE_CHECKS[id](ctx);
        if (found !== null) {
            return { id: id, drawings: found.drawings, values: found.values };
        }
    }
    return null;
}

/**
 * Three answers for "Which principle should you have followed?": the right
 * one and two others of the chapter, in an order that is the same on every
 * device (seed: any whole number of the game).
 */
function principleChoices(rightId, chapter, seed) {
    const others = principlesForChapter(chapter).filter((id) => id !== rightId);
    const picked = [];
    for (let index = 0; picked.length < 2 && others.length > 0; index++) {
        picked.push(others.splice((seed + index * 7) % others.length, 1)[0]);
    }
    const choices = [rightId, ...picked];
    // The right answer's place moves with the seed, so it is not always first.
    const place = seed % choices.length;
    choices.splice(place, 0, choices.shift());
    return choices;
}

/** The STOP letter a principle belongs to. */
function principleLetter(id) {
    return { protect: "S", threat: "T", tactic: "O" }[id] || "P";
}
