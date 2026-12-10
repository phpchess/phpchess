/**
 * The tutor's teaching choices (Tutor-10, A188, A198-A204).
 *
 * The tutor in a ladder tutor game does not play to win. It plays to teach:
 *   - it keeps the game level (its score near 0, A199), so the student is
 *     never crushed and never handed the game;
 *   - every 4 to 6 of its moves it plays one deliberate, punishable move on
 *     the chapter's theme, but only after checking that the student's best
 *     reply really shows that theme (a fork, a pin, a loose piece, mate...);
 *   - in a gentle game (chapters up to 10, games 1-3, A203) it lets the
 *     student keep a lead once they have one;
 *   - it resigns when clearly lost and offers a draw in a dead ending (A204).
 *
 * It also picks the short STOP prompt the panel shows before each student
 * move (A201): Safety, Threats, Opportunities, Plan.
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
 */

"use strict";

// ===== The numbers the tutor plays by =====

// The tutor's score it aims for: level (A199). In a gentle game, when the
// student leads, it aims to stay this much behind (A203).
const TUTOR_LEVEL_TARGET = 0;
const TUTOR_GENTLE_TARGET = -150;

// A deliberate move costs the tutor at least this much (it must be
// punishable) and at most this much (it must not look absurd).
const TUTOR_OFFER_LEAST_LOSS = 100;
const TUTOR_OFFER_MOST_LOSS = 600;

// How many candidate deliberate moves are checked, and how deep the
// student's reply is searched (phones, A198).
const TUTOR_OFFERS_CHECKED = 6;
const TUTOR_REPLY_DEPTH = 3;

// A student move that loses this much is shown as a blunder (A202).
const TUTOR_BLUNDER_LOSS = 200;

// The tutor resigns at this score or worse (A204), and offers a draw after
// this many plies (move 60) when the score is within the draw margin.
const TUTOR_RESIGN_SCORE = -500;
const TUTOR_DRAW_FROM_PLY = 120;
const TUTOR_DRAW_MARGIN = 50;

// In the opening, moves within this much of each other count as equal, and
// the tutor prefers the one that does not trade (all phases are played, A200).
const TUTOR_QUIET_MARGIN = 30;
const TUTOR_OPENING_PLIES = 30;

// ===== Small helpers =====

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

// ===== When the tutor plays a deliberate move =====

/**
 * True when this tutor move is the one for a deliberate, punishable move:
 * every 4, 5 or 6 tutor moves (the number fixed per game, A199). The first
 * comes only after the opening's first few moves.
 *
 * tutorMoveNumber: 1 for the tutor's first move in the game, then 2, 3 ...
 */
function isDeliberateTurn(gameId, tutorMoveNumber) {
    const rhythm = 4 + (tutorSeed("tutor " + gameId) % 3);   // 4, 5 or 6
    return tutorMoveNumber >= rhythm && tutorMoveNumber % rhythm === 0;
}

// ===== Choosing the tutor's move =====

/**
 * The tutor's move. Returns { move, deliberate, theme, reply }.
 *
 * scores:  every legal move, best first (scoreAllMoves).
 * offers:  checked deliberate moves (findTeachingOffers), may be empty.
 * context: { deliberateTurn, gentle, ply }
 *   deliberateTurn: isDeliberateTurn() for this move;
 *   gentle: a gentle game (A203);
 *   ply: the game's ply before this move.
 */
function chooseTutorMove(scores, offers, context) {
    const best = scores[0];

    // 1. The deliberate move on the chapter's theme, when it is due.
    if (context.deliberateTurn && offers.length > 0) {
        const offer = offers[0];
        return { move: offer.move, deliberate: true, theme: offer.theme, reply: offer.reply };
    }

    // 2. Losing (below the target): play the best move, as a strong player would.
    const target = context.gentle && tutorValue(best) <= 0 ? TUTOR_GENTLE_TARGET : TUTOR_LEVEL_TARGET;
    if (tutorValue(best) <= target) {
        return { move: best.move, deliberate: false, theme: "", reply: "" };
    }

    // 3. Ahead: the move whose score comes closest to the target, never one
    //    that walks into mate. In the opening, a quiet move beats an equal trade.
    let chosen = best;
    for (const scored of scores) {
        if (scored.mateIn !== null && scored.mateIn !== undefined && scored.mateIn < 0) {
            continue;
        }
        const distance = Math.abs(tutorValue(scored) - target);
        const chosenDistance = Math.abs(tutorValue(chosen) - target);
        const isCloser = distance < chosenDistance;
        const isQuieterTwin = context.ply < TUTOR_OPENING_PLIES && chosen.isCapture && !scored.isCapture
            && Math.abs(distance - chosenDistance) <= TUTOR_QUIET_MARGIN;
        if (isCloser || isQuieterTwin) {
            chosen = scored;
        }
    }
    return { move: chosen.move, deliberate: false, theme: "", reply: "" };
}

/**
 * "resign", "draw" or "" (A204): the tutor resigns at -5 or worse, or when
 * it is mated by force; it offers a draw after move 60 in a level ending.
 */
function tutorEnding(scores, ply) {
    const best = scores[0];
    if (best === undefined) {
        return "";
    }
    if ((best.mateIn !== null && best.mateIn !== undefined && best.mateIn < 0) || tutorValue(best) <= TUTOR_RESIGN_SCORE) {
        return "resign";
    }
    if (ply >= TUTOR_DRAW_FROM_PLY && Math.abs(tutorValue(best)) <= TUTOR_DRAW_MARGIN) {
        return "draw";
    }
    return "";
}

// ===== The student's move =====

/**
 * True when the student's move loses TUTOR_BLUNDER_LOSS or more against
 * their best move (A202). studentScores: the student's moves, best first.
 */
function isBlunder(studentScores, playedMove) {
    const played = studentScores.find((scored) => scored.move === playedMove);
    if (played === undefined || studentScores.length === 0) {
        return false;
    }
    return tutorValue(studentScores[0]) - tutorValue(played) >= TUTOR_BLUNDER_LOSS;
}

// ===== The STOP prompt (A201) =====

/**
 * The prompt the panel shows before the student's move:
 * { letter: "S"|"T"|"O"|"P", key, values, arrows }.
 * key is a text in lang/en.php ("tutor.prompt...."); arrows are drawn only
 * when explaining, in early chapters after a nudge (A203).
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

// ===== Engine helpers =====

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
 * The deliberate moves the tutor could play now (engine, A199): each loses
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
 * The tutor's idea in the student's position (engine, "See it from my side",
 * A201): the move the tutor would play if it were its turn now. Empty when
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
