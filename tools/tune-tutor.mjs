/*****************************
 * TUNING THE LADDER'S TUTOR *
 *****************************/

/**
 * Tuning the ladder's tutor (development only).
 *
 * Plays tutor games in Node against computer players of the chapter's
 * strength, with the very files the phones run (GarboChess, our engine
 * helpers, the review's detectors, tutor-chooser.js), and prints per chapter
 * what the tutor did:
 *   - results from the student's side (the gentle games should be won);
 *   - how level the game stayed (average and largest |score| after the
 *     tutor's moves; the aim is about one pawn);
 *   - deliberate moves per game, and how often the student found the reply;
 *   - resignations and draw offers;
 *   - the time per tutor move (the phone budget);
 *   - game length in moves: average, longest, how many past move 60;
 *   - how the tutor chose: level, chapter level, blatant, deliberate.
 *
 * Any number in tutor-chooser.js can be tried without editing it:
 *   --set=TUTOR_OFFER_MOST_LOSS=400 --set=TUTOR_RESIGN_SCORE=-700
 * The file itself is never changed; copy the numbers in by hand when happy.
 *
 * The "student" is a computer player (computer-players.json) whose Elo is
 * nearest the chapter's middle; it is weaker than a child in odd ways, so the
 * numbers compare settings with each other, they do not predict a person.
 *
 * Usage (the user starts it; a few minutes per chapter at depth 4):
 *   node tools/tune-tutor.mjs                          chapters 1, 6, 10, 15, 20; 6 games each
 *   node tools/tune-tutor.mjs --chapters=3,8 --games=10 --depth=5
 *   node tools/tune-tutor.mjs --set=TUTOR_LEVEL_TARGET=50
 *   node tools/tune-tutor.mjs --json=storage/tuning/run1.json     also save every game
 *
 * Keep the start positions, themes and gentle rule below in line with
 * src/Domain/Ladder/Ladder.php (tutorStartFen, tutorThemes, isSafeTutorGame).
 */

import { readFileSync, writeFileSync, mkdirSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";
import { applyMove, sideToMoveState, tooLittleMaterial, repetitionKey } from "./calibration/play-game.mjs";
import { PLAYERS_FILE } from "./build-player-settings.mjs";

const projectFolder = join(dirname(fileURLToPath(import.meta.url)), "..");

/*******************************************
 * TUNE TUTOR SCRIPT: COMMAND-LINE OPTIONS *
 *******************************************/

function option(name, fallback) {
    const found = process.argv.find((argument) => argument.startsWith("--" + name + "="));
    return found ? found.slice(name.length + 3) : fallback;
}
const chapters = option("chapters", "1,6,10,15,20").split(",").map(Number);
const gamesPerChapter = Number(option("games", "6"));
const depth = Math.min(5, Number(option("depth", "4")));   // never deeper than the phones
const jsonFile = option("json", "");
const overrides = process.argv.filter((argument) => argument.startsWith("--set=")).map((argument) => argument.slice(6).split("="));

// A game this long is stopped and counted as a draw.
const MAX_PLIES = 200;

/******************************************************************
 * TUNE TUTOR SCRIPT: THE LADDER'S RULES (COPIED FROM LADDER.PHP) *
 ******************************************************************/

const NORMAL_START = "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1";
const TUTOR_START_FENS = {
    1: "4k3/pppp1ppp/8/8/8/8/PPPP1PPP/4K3 w - - 0 1",
    2: "2b1k3/pppp1ppp/8/8/8/8/PPPP1PPP/2B1K3 w - - 0 1",
    3: "1n2k3/pppp1ppp/8/8/8/8/PPPP1PPP/1N2K3 w - - 0 1",
    4: "r3k3/pppp1ppp/8/8/8/8/PPPP1PPP/R3K3 w - - 0 1",
    5: "3qk3/pppp1ppp/8/8/8/8/PPPP1PPP/3QK3 w - - 0 1",
    6: "rnb1kbnr/pppppppp/8/8/8/8/PPPPPPPP/RNB1KBNR w KQkq - 0 1",
};
function tutorThemes(chapter) {
    if (chapter <= 5) {
        return ["wins_hanging"];
    }
    return chapter === 6 ? ["wins_hanging", "mate"] : ["fork", "pin", "skewer", "wins_hanging", "mate"];
}
function studentColour(chapter, slot) {
    if (TUTOR_START_FENS[chapter] !== undefined) {
        return "w";
    }
    return slot % 2 === 1 ? "w" : "b";
}
function isGentle(chapter, slot) {
    return chapter <= 10 && slot <= 3;
}

/********************************************************************
 * TUNE TUTOR SCRIPT: THE ENGINE WITH THE TUTOR, NUMBERS OVERRIDDEN *
 ********************************************************************/

/** tutor-chooser.js with "const NAME = value;" replaced for each --set. */
function tutorCode() {
    let code = readFileSync(join(projectFolder, "public/assets/js/engine/tutor-chooser.js"), "utf8");
    for (const [name, value] of overrides) {
        const pattern = new RegExp("const " + name + " = [^;]+;");
        if (!pattern.test(code)) {
            throw new Error("No number called " + name + " in tutor-chooser.js");
        }
        code = code.replace(pattern, "const " + name + " = " + value + ";");
    }
    return code;
}

function loadTutorEngine() {
    const files = [
        "public/assets/vendor/garbochess/garbochess.js",
        "public/assets/js/engine/move-chooser.js",
        "public/assets/js/engine/opening-book.js",
        "public/assets/js/engine/garbochess-engine.js",
        "public/assets/js/review/detectors.js",
    ].map((file) => readFileSync(join(projectFolder, file), "utf8"));
    const names = [
        "loadPosition", "GenerateValidMoves", "FormatMove", "MakeMove", "GetFen", "isCaptureMove",
        "scoreAllMoves", "decideMove", "settingsForGame",
        "chooseTutorMove", "tutorEnding", "isDeliberateTurn", "findTeachingOffers", "findBlatantMove", "isBlunder", "tutorValue",
    ];
    const exportCode = "\nreturn {" + names.map((name) => name + ": " + name).join(", ")
        + ", get g_board() { return g_board; }, get g_inCheck() { return g_inCheck; } };";
    const create = new Function("self", "postMessage", "importScripts", files.join("\n;\n") + "\n;\n" + tutorCode() + exportCode);
    return create({}, () => {}, () => {});
}

const engine = loadTutorEngine();

/**********************************
 * TUNE TUTOR SCRIPT: THE STUDENT *
 **********************************/

const players = JSON.parse(readFileSync(PLAYERS_FILE, "utf8"));

/** The computer player nearest the chapter's middle rating. */
function studentFor(chapter) {
    const middle = chapter * 100 - 50;
    return players.reduce((best, player) => (Math.abs(player.elo - middle) < Math.abs(best.elo - middle) ? player : best));
}

/*************************************
 * TUNE TUTOR SCRIPT: ONE TUTOR GAME *
 *************************************/

function playTutorGame(chapter, slot) {
    const gameId = "tune-" + chapter + "-" + slot;
    const student = studentFor(chapter);
    const studentSettings = engine.settingsForGame(student.engine, gameId);
    const studentSide = studentColour(chapter, slot);
    const gentle = isGentle(chapter, slot);
    const tutorChapterSettings = engine.settingsForGame(student.engine, gameId + "-tutor");
    let fen = TUTOR_START_FENS[chapter] || NORMAL_START;
    const facts = { chapter, slot, gentle, student: student.name, result: "", reason: "", plies: 0,
        deliberate: 0, found: 0, scores: [], tutorMilliseconds: [], reasons: {} };
    const seen = new Map();
    let tutorMoves = 0;
    let waitingReply = "";
    let giftOwed = false;

    for (let ply = 0; ply < MAX_PLIES; ply++) {
        const state = sideToMoveState(engine, fen);
        const sideToMove = fen.split(" ")[1];
        if (state.noMoves) {
            facts.result = state.inCheck ? (sideToMove === studentSide ? "lost" : "won") : "drawn";
            facts.reason = state.inCheck ? "mate" : "stalemate";
            break;
        }
        let move;
        if (sideToMove === studentSide) {
            move = engine.decideMove(fen, studentSettings, gameId, ply, null).move;
            if (waitingReply !== "" && move === waitingReply) {
                facts.found++;
                giftOwed = true;
            }
            waitingReply = "";
        } else {
            // The tutor, as tutor.worker.js does it.
            const startedAt = performance.now();
            tutorMoves++;
            const scores = engine.scoreAllMoves(fen, depth);
            const ending = engine.tutorEnding(scores, ply, fen);
            if (ending === "resign") {
                facts.result = "won";
                facts.reason = "tutor resigned";
                break;
            }
            if (ending === "draw") {
                facts.result = "drawn";
                facts.reason = "draw offered";
                break;
            }
            const deliberateTurn = engine.isDeliberateTurn(gameId, tutorMoves, ply);
            const offers = deliberateTurn ? engine.findTeachingOffers(fen, scores, tutorThemes(chapter), depth) : [];
            // When behind, the tutor plays like the chapter's computer player,
            // here the same player as the student, capped at the tuning depth.
            const chapterMove = engine.tutorValue(scores[0]) <= 0 ? engine.decideMove(fen, tutorChapterSettings, gameId, ply, null).move : "";
            const blatant = engine.findBlatantMove(fen);
            if (engine.tutorValue(scores[0]) >= 0) {
                giftOwed = false;
            }
            const choice = engine.chooseTutorMove(scores, offers, { deliberateTurn, gentle, ply, blatant, chapterMove, giftOwed });
            facts.reasons[choice.reason] = (facts.reasons[choice.reason] || 0) + 1;
            facts.tutorMilliseconds.push(Math.round(performance.now() - startedAt));
            facts.scores.push(engine.tutorValue(scores.find((scored) => scored.move === choice.move)));
            if (choice.deliberate) {
                facts.deliberate++;
                waitingReply = choice.reply;
            }
            move = choice.move;
        }
        fen = applyMove(engine, fen, move).fen;
        facts.plies = ply + 1;
        const key = repetitionKey(fen);
        seen.set(key, (seen.get(key) || 0) + 1);
        if (seen.get(key) >= 3 || tooLittleMaterial(fen)) {
            facts.result = "drawn";
            facts.reason = seen.get(key) >= 3 ? "repetition" : "material";
            break;
        }
    }
    if (facts.result === "") {
        facts.result = "drawn";
        facts.reason = "length limit";
    }
    return facts;
}

/*********************************
 * TUNE TUTOR SCRIPT: THE REPORT *
 *********************************/

function average(numbers) {
    return numbers.length === 0 ? 0 : numbers.reduce((sum, number) => sum + number, 0) / numbers.length;
}

/** How often the tutor chose each way: "level 40, chapter level 12, blatant 3, deliberate 5". */
function reasonSummary(games) {
    const totals = {};
    for (const game of games) {
        for (const [reason, count] of Object.entries(game.reasons)) {
            totals[reason] = (totals[reason] || 0) + count;
        }
    }
    return Object.entries(totals).map(([reason, count]) => reason + " " + count).join(", ");
}

const allGames = [];
console.log("Tutor tuning: depth " + depth + ", " + gamesPerChapter + " games per chapter"
    + (overrides.length > 0 ? ", " + overrides.map((pair) => pair.join("=")).join(" ") : ""));
console.log("chapter | student            | W-D-L  | moves avg/max/>60 | level avg/max | deliberate/game | found | resigns | draws | ms/move avg/max | tutor's choices");
for (const chapter of chapters) {
    const games = [];
    for (let slot = 1; slot <= gamesPerChapter; slot++) {
        games.push(playTutorGame(chapter, ((slot - 1) % 10) + 1));
    }
    allGames.push(...games);
    const count = (result) => games.filter((game) => game.result === result).length;
    const levels = games.flatMap((game) => game.scores.map((score) => Math.abs(Math.max(-2000, Math.min(2000, score)))));
    const times = games.flatMap((game) => game.tutorMilliseconds);
    const deliberate = games.reduce((sum, game) => sum + game.deliberate, 0);
    const found = games.reduce((sum, game) => sum + game.found, 0);
    console.log([
        String(chapter).padStart(7),
        games[0].student.padEnd(18),
        (count("won") + "-" + count("drawn") + "-" + count("lost")).padEnd(6),
        (Math.round(average(games.map((game) => game.plies)) / 2) + "/" + Math.ceil(Math.max(...games.map((game) => game.plies)) / 2)
            + "/" + games.filter((game) => game.plies > 120).length).padStart(17),
        (Math.round(average(levels)) + "/" + Math.max(0, ...levels)).padStart(13),
        (deliberate / games.length).toFixed(1).padStart(15),
        (deliberate === 0 ? "-" : Math.round(100 * found / deliberate) + "%").padStart(5),
        String(games.filter((game) => game.reason === "tutor resigned").length).padStart(7),
        String(games.filter((game) => game.reason === "draw offered").length).padStart(5),
        (Math.round(average(times)) + "/" + Math.max(0, ...times)).padStart(15),
        reasonSummary(games),
    ].join(" | "));
}

if (jsonFile !== "") {
    const path = join(projectFolder, jsonFile);
    mkdirSync(dirname(path), { recursive: true });
    writeFileSync(path, JSON.stringify({ depth, overrides, games: allGames }, null, 2));
    console.log("Every game saved in " + jsonFile);
}
