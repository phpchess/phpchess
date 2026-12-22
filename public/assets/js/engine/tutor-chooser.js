/********************************
 * THE TUTOR'S TEACHING CHOICES *
 ********************************/

/**
 * The tutor's teaching choices.
 *
 * The tutor in a ladder tutor game does not play to win. It plays to teach:
 *   - it keeps the game level (its score near 0), so the student is
 *     never crushed and never handed the game;
 *   - every 4 to 6 of its moves it plays one deliberate, punishable move on
 *     the chapter's theme, but only after checking that the student's best
 *     reply really shows that theme (a fork, a pin, a loose piece, mate...);
 *   - in a gentle game (chapters up to 10, games 1-3) it lets the
 *     student keep a lead once they have one;
 *   - when behind it plays at the chapter's strength, so a lead the student
 *     earns is kept, but it takes blatant mistakes;
 *   - games last about 40 moves; it resigns or offers a draw, but lets
 *     a student who leads in an ending win it.
 *
 * It also picks the short STOP prompt the panel shows before each student
 * move: Safety, Threats, Opportunities, Plan.
 *
 * Plain script: loaded with importScripts() in tutor.worker.js after
 * GarboChess, garbochess-engine.js and review/detectors.js, and by the tests.
 * The functions that only decide (chooseTutorMove, tutorEnding,
 * isDeliberateTurn, pickPrompt, isBlunder) use nothing from the engine and
 * can be tested with made-up scores. findTeachingOffers and the helpers
 * marked "engine" use the engine.
 *
 * Scores are in centipawns (100 = one pawn) from the side to move's view,
 * as scoreAllMoves gives them: { move, centipawns, mateIn, isCapture, ... }.
 *
 * Loaded by engine/tutor-opponent.js, engine/tutor.worker.js,
 * src/Domain/Ladder/LadderBook.php and templates/play/game.php.
 */

"use strict";

/********************************************************
 * TUTOR CHOOSER SCRIPT: THE NUMBERS THE TUTOR PLAYS BY *
 ********************************************************/

// The tutor's score it aims for: level. In a gentle game, when the
// student leads, it aims to stay this much behind.
const TUTOR_LEVEL_TARGET = 0;
const TUTOR_GENTLE_TARGET = -150;

// A deliberate move costs the tutor at least this much (it must be
// punishable) and at most this much (it must not look absurd).
const TUTOR_OFFER_LEAST_LOSS = 100;
const TUTOR_OFFER_MOST_LOSS = 500;   // one minor piece at most

// How many candidate deliberate moves are checked, and how deep the
// student's reply is searched (phones).
const TUTOR_OFFERS_CHECKED = 6;
const TUTOR_REPLY_DEPTH = 3;

// A student move that loses this much is shown as a blunder.
const TUTOR_BLUNDER_LOSS = 200;

// The end: the tutor resigns at this score or worse, but not
// in an ending, where the student learns to win it. From move 60 it offers
// a draw within the draw margin; from move 70 outside such an ending; at
// move 100 always.
const TUTOR_RESIGN_SCORE = -500;
const TUTOR_DRAW_FROM_PLY = 120;
const TUTOR_DRAW_MARGIN = 150;
const TUTOR_LATE_DRAW_PLY = 140;
const TUTOR_LAST_PLY = 200;

// An ending: at most this many pieces besides kings and pawns, both sides together.
const TUTOR_ENDING_PIECES = 4;

// Game length (about 40 moves). Moves within this much of each other
// count as equal: before TUTOR_TRADES_FROM_PLY (move 25) the tutor prefers
// the one that does not trade, after it the one that does.
const TUTOR_QUIET_MARGIN = 30;
const TUTOR_TRADES_FROM_PLY = 50;

// From move 40 the deliberate moves come every 2-3 tutor moves.
const TUTOR_LATE_RHYTHM_PLY = 80;

// A blatant mistake: a capture found at depth 2 that wins this much.
const TUTOR_BLATANT_DEPTH = 2;
const TUTOR_BLATANT_GAIN = 200;
const TUTOR_BLATANT_LIMIT = 600;

/***************************************
 * TUTOR CHOOSER SCRIPT: SMALL HELPERS *
 ***************************************/

/** A score as one number: mates far above and below any centipawn score. */
function tutorValue(scored) {
    if (scored.mateIn !== null && scored.mateIn !== undefined) {
        return scored.mateIn > 0 ? 100000 - scored.mateIn : -100000 - scored.mateIn;
    }
    return scored.centipawns;
}

/** A whole number from a text, the same on every device (for the 4-6 move rhythm). */
function tutorSeed(text) {
    let seed = 7;
    for (let index = 0; index < text.length; index++) {
        seed = (seed * 31 + text.charCodeAt(index)) % 1000003;
    }
    return seed;
}

/****************************************************************
 * TUTOR CHOOSER SCRIPT: WHEN THE TUTOR PLAYS A DELIBERATE MOVE *
 ****************************************************************/

/**
 * True when this tutor move is the one for a deliberate, punishable move:
 * every 4, 5 or 6 tutor moves (the number fixed per game); from move
 * 40 every 2 or 3. The first comes only after the opening's first moves.
 *
 * tutorMoveNumber: 1 for the tutor's first move in the game, then 2, 3 ...
 * ply: the game's ply now.
 */
function isDeliberateTurn(gameId, tutorMoveNumber, ply = 0) {
    const late = ply >= TUTOR_LATE_RHYTHM_PLY;
    const rhythm = late ? 2 + (tutorSeed("late " + gameId) % 2) : 4 + (tutorSeed("tutor " + gameId) % 3);
    return tutorMoveNumber >= rhythm && tutorMoveNumber % rhythm === 0;
}

/** True when the FEN is an ending: few pieces besides kings and pawns. */
function isEnding(fen) {
    const pieces = fen.split(" ")[0].replace(/[^nbrqNBRQ]/g, "");
    return pieces.length <= TUTOR_ENDING_PIECES;
}

/***************************************************
 * TUTOR CHOOSER SCRIPT: CHOOSING THE TUTOR'S MOVE *
 ***************************************************/

/**
 * The tutor's move. Returns { move, deliberate, theme, reply, reason }.
 *
 * scores:  every legal move, best first (scoreAllMoves).
 * offers:  checked deliberate moves (findTeachingOffers), may be empty.
 * context: { deliberateTurn, gentle, ply, blatant, chapterMove }
 *   deliberateTurn: isDeliberateTurn() for this move;
 *   gentle: a gentle game;
 *   ply: the game's ply before this move;
 *   blatant: the move that punishes a blatant student mistake (findBlatantMove), or "";
 *   chapterMove: the move the computer player of the chapter's strength would play;
 *   giftOwed: true while the student's lead comes from a deliberate move they
 *     took: then the tutor plays its best until the game is level again.
 */
function chooseTutorMove(scores, offers, context) {
    const best = scores[0];
    const choice = (move, reason) => ({ move: move, deliberate: false, theme: "", reply: "", loss: 0, reason: reason });

    // 1. A blatant mistake is taken, to bring the game back to level.
    //    Not when the tutor is already far ahead: then it steers back to level instead.
    if (context.blatant && tutorValue(best) <= TUTOR_BLATANT_LIMIT) {
        return choice(context.blatant, "blatant");
    }

    // 2. The deliberate move on the chapter's theme, when it is due.
    if (context.deliberateTurn && offers.length > 0) {
        const offer = offers[0];
        return { move: offer.move, deliberate: true, theme: offer.theme, reply: offer.reply, loss: offer.loss, reason: "deliberate" };
    }

    // 3. Behind because of a gift: the best move, back to level.
    if (context.giftOwed && tutorValue(best) < TUTOR_LEVEL_TARGET) {
        return choice(best.move, "gift back");
    }

    // 4. Behind (the student leads): play at the chapter's strength, never
    //    stronger, so an earned lead is kept. A gentle game aims lower.
    const target = context.gentle && tutorValue(best) <= 0 ? TUTOR_GENTLE_TARGET : TUTOR_LEVEL_TARGET;
    if (tutorValue(best) <= target) {
        return choice(context.chapterMove || best.move, "chapter level");
    }

    // 5. Ahead: the move whose score comes closest to the target, never one
    //    that walks into mate. Equal moves: quiet before move 25, trades after.
    const wantsTrades = context.ply >= TUTOR_TRADES_FROM_PLY;
    let chosen = best;
    for (const scored of scores) {
        if (scored.mateIn !== null && scored.mateIn !== undefined && scored.mateIn < 0) {
            continue;
        }
        const distance = Math.abs(tutorValue(scored) - target);
        const chosenDistance = Math.abs(tutorValue(chosen) - target);
        const isCloser = distance < chosenDistance - TUTOR_QUIET_MARGIN;
        const isEqual = Math.abs(distance - chosenDistance) <= TUTOR_QUIET_MARGIN;
        const isBetterKind = scored.isCapture === wantsTrades && chosen.isCapture !== wantsTrades;
        const isNearerTwin = isEqual && scored.isCapture === chosen.isCapture && distance < chosenDistance;
        if (isCloser || (isEqual && isBetterKind) || isNearerTwin) {
            chosen = scored;
        }
    }
    return choice(chosen.move, "level");
}

/**
 * "resign", "draw" or "". fen: the position (for "ending").
 *   - resign: mated by force, or 5 pawns behind before the ending;
 *   - draw: from move 60 within 1.5 pawns; from move 70 unless the student
 *     is ahead in an ending (they learn to win it); at move 100 always.
 */
function tutorEnding(scores, ply, fen) {
    const best = scores[0];
    if (best === undefined) {
        return "";
    }
    const value = tutorValue(best);
    const ending = isEnding(fen);
    const studentWinsEnding = ending && value < -TUTOR_DRAW_MARGIN;
    if (best.mateIn !== null && best.mateIn !== undefined && best.mateIn < 0 && !ending) {
        return "resign";
    }
    if (value <= TUTOR_RESIGN_SCORE && !ending) {
        return "resign";
    }
    if (ply >= TUTOR_LAST_PLY) {
        return "draw";
    }
    if (ply >= TUTOR_DRAW_FROM_PLY && Math.abs(value) <= TUTOR_DRAW_MARGIN) {
        return "draw";
    }
    if (ply >= TUTOR_LATE_DRAW_PLY && !studentWinsEnding) {
        return "draw";
    }
    return "";
}

/********************************************
 * TUTOR CHOOSER SCRIPT: THE STUDENT'S MOVE *
 ********************************************/

/**
 * True when the student's move loses TUTOR_BLUNDER_LOSS or more against
 * their best move. studentScores: the student's moves, best first.
 */
function isBlunder(studentScores, playedMove) {
    const played = studentScores.find((scored) => scored.move === playedMove);
    if (played === undefined || studentScores.length === 0) {
        return false;
    }
    return tutorValue(studentScores[0]) - tutorValue(played) >= TUTOR_BLUNDER_LOSS;
}

/*****************************************
 * TUTOR CHOOSER SCRIPT: THE STOP PROMPT *
 *****************************************/

/**
 * The prompt the panel shows before the student's move:
 * { letter: "S"|"T"|"O"|"P", key, values, arrows }.
 * key is a text in lang/en.php ("tutor.prompt...."); arrows are drawn only
 * when explaining, in early chapters after a nudge.
 *
 * facts: {
 *   offer:        the tutor's deliberate move just played ({ theme, reply }), or null;
 *   explain:      true to explain with an arrow (later chapters at once, early ones after a miss);
 *   tutorKinds:   pattern kinds of the tutor's last move (patternKindsOf), e.g. ["fork"];
 *   tutorMove:    the tutor's last move ("e2e4"), or "";
 *   looseSquares: squares of the student's loose (hanging) pieces, e.g. ["f3"];
 *   ply:          the game's ply now
 * }
 */
function pickPrompt(facts) {
    // O: the deliberate move. Ask first; explain with the reply's arrow.
    if (facts.offer) {
        const square = facts.offer.reply.slice(0, 2);
        if (facts.explain) {
            return {
                letter: "O", key: "tutor.prompt.offer_explain", values: { theme: facts.offer.theme, square: square },
                arrows: [{ from: facts.offer.reply.slice(0, 2), to: facts.offer.reply.slice(2, 4), kind: "good" }],
            };
        }
        return { letter: "O", key: "tutor.prompt.offer", values: { theme: facts.offer.theme, square: square }, arrows: [] };
    }

    // T: the tutor's last move made a threat.
    if (facts.tutorKinds.length > 0 && facts.tutorMove !== "") {
        return {
            letter: "T", key: "tutor.prompt.threat", values: { theme: facts.tutorKinds[0], square: facts.tutorMove.slice(2, 4) },
            arrows: facts.explain ? [{ from: facts.tutorMove.slice(0, 2), to: facts.tutorMove.slice(2, 4), kind: "threat" }] : [],
        };
    }

    // S: one of the student's pieces is loose.
    if (facts.looseSquares.length > 0) {
        return { letter: "S", key: "tutor.prompt.safety", values: { square: facts.looseSquares[0] }, arrows: [] };
    }

    // P: a plan nudge, one of three in turn.
    const number = (Math.floor(facts.ply / 2) % 3) + 1;
    return { letter: "P", key: "tutor.prompt.plan_" + number, values: {}, arrows: [] };
}

/****************************************
 * TUTOR CHOOSER SCRIPT: ENGINE HELPERS *
 ****************************************/

/** The FEN after a move (engine). Empty when the move is not legal. */
function fenAfterMove(fen, uci) {
    loadPosition(fen);
    const move = GenerateValidMoves().find((candidate) => FormatMove(candidate) === uci);
    if (move === undefined) {
        return "";
    }
    MakeMove(move);
    const after = GetFen();
    UnmakeMove(move);
    return after;
}

/**
 * The patterns the student's best reply shows after a tutor move (engine,
 * detectors): patternKindsOf, plus "mate" when the reply mates or starts a
 * forced mate. Returns { reply, kinds, gain }.
 */
function replyPatterns(fenAfter, depth) {
    const replies = scoreAllMoves(fenAfter, depth);
    if (replies.length === 0) {
        return { reply: "", kinds: [], gain: 0 };
    }
    const best = replies[0];
    const kinds = patternKindsOf(fenAfter, best.move);
    if (best.mateIn !== null && best.mateIn > 0) {
        kinds.push("mate");
    }
    return { reply: best.move, kinds: kinds, gain: tutorValue(best) };
}

/**
 * The deliberate moves the tutor could play now (engine): each loses
 * a little (TUTOR_OFFER_LEAST_LOSS to TUTOR_OFFER_MOST_LOSS) and the
 * student's best reply shows one of the chapter's themes. Cheapest first.
 * Returns [{ move, theme, reply, loss }].
 *
 * scores: the tutor's moves, best first (scoreAllMoves(fen, depth)).
 * themes: the chapter's themes (Ladder::tutorThemes), e.g. ["fork", "wins_hanging"].
 */
function findTeachingOffers(fen, scores, themes, depth) {
    if (scores.length === 0) {
        return [];
    }
    const bestValue = tutorValue(scores[0]);
    const candidates = scores.filter((scored) => {
        const loss = bestValue - tutorValue(scored);
        return loss >= TUTOR_OFFER_LEAST_LOSS && loss <= TUTOR_OFFER_MOST_LOSS;
    });
    // The smallest losses first: the least strange-looking moves are checked.
    candidates.sort((first, second) => (bestValue - tutorValue(first)) - (bestValue - tutorValue(second)));

    const offers = [];
    for (const scored of candidates.slice(0, TUTOR_OFFERS_CHECKED)) {
        const fenAfter = fenAfterMove(fen, scored.move);
        if (fenAfter === "") {
            continue;
        }
        const found = replyPatterns(fenAfter, Math.min(depth, TUTOR_REPLY_DEPTH));
        const theme = themes.find((wanted) => found.kinds.includes(wanted));
        if (theme !== undefined && found.gain >= TUTOR_OFFER_LEAST_LOSS) {
            offers.push({ move: scored.move, theme: theme, reply: found.reply, loss: bestValue - tutorValue(scored) });
        }
    }
    return offers;
}

/**
 * The move that punishes a blatant student mistake (engine), or "":
 * at depth 2 (the capture plus one ply), a mate, or a capture that scores
 * TUTOR_BLATANT_GAIN or more above the best move that captures nothing:
 * material that is there only now. Subtler chances are left to the chapter level.
 */
function findBlatantMove(fen) {
    const quick = scoreAllMoves(fen, TUTOR_BLATANT_DEPTH);
    const bestCapture = quick.find((scored) => scored.isCapture);
    const bestQuiet = quick.find((scored) => !scored.isCapture);
    if (quick.length > 0 && quick[0].mateIn !== null && quick[0].mateIn > 0) {
        return quick[0].move;
    }
    if (bestCapture === undefined) {
        return "";
    }
    const quietValue = bestQuiet === undefined ? -100000 : tutorValue(bestQuiet);
    return tutorValue(bestCapture) - quietValue >= TUTOR_BLATANT_GAIN ? bestCapture.move : "";
}

/**
 * The tutor's idea in the student's position (engine, "See it from my side"): the move the tutor would play if it were its turn now. Empty when
 * the student is in check (no turn can be skipped then).
 */
function tutorIdea(fen, depth) {
    const parts = fen.split(" ");
    parts[1] = parts[1] === "w" ? "b" : "w";
    parts[3] = "-";
    const swapped = parts.join(" ");
    loadPosition(fen);
    if (g_inCheck) {
        return "";
    }
    const scores = scoreAllMoves(swapped, Math.min(depth, TUTOR_REPLY_DEPTH));
    return scores.length > 0 ? scores[0].move : "";
}
