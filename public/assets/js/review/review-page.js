/*****************************************
 * THE ANALYSIS AND REVIEW PROGRESS PAGE *
 *****************************************/

/**
 * The analysis and review progress page.
 *
 * The steps, all in the player's browser with analysis.worker.js:
 *   1. Probe: when no depth is stored yet, the worker times one search and
 *      picks the depth for this device (4, 5 or 6). It is stored with the
 *      facts, so the analysis keeps it when the page is opened again.
 *   2. First pass: every ply from where the stored facts end, sent in
 *      batches of data-batch plies (the first batch is the first ten moves,
 *      so the first notes show after a few seconds). The server answers
 *      with the notes of those plies, which are added to the list.
 *   3. Second pass: when every ply is stored, the server names the plies
 *      with big swings and mates (refinePlies); they are searched again,
 *      deeper (refineDepth), and sent with final=1. The server then writes
 *      the board and answers with its address, where the page goes.
 *
 * Closing the page loses at most the current batch: the next visit
 * continues from the stored plies.
 *
 * Loaded by src/Http/Web/ReviewController.php and
 * templates/review/progress.php.
 */

"use strict";

(function () {
    const root = document.getElementById("review-page");
    if (!root) {
        return;
    }
    const moves = JSON.parse(root.dataset.moves);
    const fens = JSON.parse(root.dataset.fens);
    const isFromStart = root.dataset.startFen === "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1";
    const batchSize = Number(root.dataset.batch);
    const progress = document.getElementById("review-progress");
    const status = document.getElementById("review-status");
    const notesList = document.getElementById("review-notes");
    const symbolSigns = { 1: "!", 2: "?", 4: "??", 6: "?!" };

    let depth = Number(root.dataset.depth);   // 0: not known yet, the worker probes
    let pliesDone = Number(root.dataset.pliesDone);
    let waiting = [];                         // first-pass facts not sent yet
    let refineQueue = null;                   // second pass: the plies still to search, or null
    let refineDepth = 0;
    let refined = [];                         // second-pass facts
    let refineTotal = 12;                     // second pass: plies to search (at most 12, GameReviews::MAX_REFINE) until known

    // ===== Showing progress and notes =====

    /**
     * The bar counts every step, not only the moves: the moves of the
     * first pass, the plies of the second pass and writing the board. So it
     * reaches the end just when the board opens.
     */
    function showProgress() {
        const done = Math.min(moves.length, pliesDone + waiting.length);
        const refineDone = refineQueue === null ? 0 : refineTotal - refineQueue.length;
        progress.max = moves.length + refineTotal + 1;
        progress.value = done + refineDone;
        status.textContent = root.dataset.textProgress
            .replace("{done}", String(done))
            .replace("{total}", String(moves.length));
    }

    function showNotes(notes) {
        for (const note of notes) {
            if (note.comment === "" && note.symbols.length === 0) {
                continue;
            }
            const item = document.createElement("li");
            const moveNumber = Math.floor(note.ply / 2) + 1;
            const sign = note.symbols.map((code) => symbolSigns[code] || "").join("");
            const label = document.createElement("strong");
            label.textContent = moveNumber + (note.ply % 2 === 0 ? ". " : "... ") + note.san + sign;
            item.appendChild(label);
            if (note.comment !== "") {
                item.appendChild(document.createTextNode(" " + note.comment));
            }
            notesList.appendChild(item);
        }
    }

    function fail() {
        status.textContent = root.dataset.textFailed;
    }

    // ===== Talking to the server =====

    /** Sends the waiting facts (and the second pass's, with final=1); returns the server's answer. */
    function send(isFinal) {
        const form = new FormData();
        form.append("_csrf", root.dataset.csrf);
        form.append("mode", root.dataset.mode);
        form.append("facts", JSON.stringify(waiting));
        form.append("refined", JSON.stringify(refined));
        form.append("final", isFinal ? "1" : "0");
        return fetch(root.dataset.factsUrl, { method: "POST", body: form, credentials: "same-origin" })
            .then((response) => response.ok ? response.json() : Promise.reject(new Error("HTTP " + response.status)))
            .then((answer) => {
                waiting = [];
                refined = [];
                pliesDone = answer.pliesDone;
                showNotes(answer.notes || []);
                showProgress();
                return answer;
            });
    }

    // ===== The worker =====

    const worker = new Worker(root.dataset.workerUrl);
    worker.onerror = fail;

    function analyse(ply, atDepth) {
        worker.postMessage({
            type: "analyse",
            ply: ply,
            fen: fens[ply],
            played: moves[ply],
            movesSoFar: isFromStart ? moves.slice(0, ply) : null,
            depth: atDepth,
        });
    }

    /** The next step: first pass, then the second pass, then the board. */
    function next() {
        // Second pass running: the next ply to search again, or the final send.
        if (refineQueue !== null) {
            if (refineQueue.length > 0) {
                analyse(refineQueue.shift(), refineDepth);
                showProgress();
                return;
            }
            send(true).then((answer) => {
                if (answer.boardUrl) {
                    status.textContent = root.dataset.textDone;
                    progress.value = progress.max;
                    window.location.href = answer.boardUrl;
                }
            }).catch(fail);
            return;
        }

        // First pass: a full batch, or the end of the game, goes to the server.
        const ply = pliesDone + waiting.length;
        if (ply >= moves.length || waiting.length >= batchSize) {
            send(false).then((answer) => {
                if (answer.boardUrl) {
                    window.location.href = answer.boardUrl;
                } else if (pliesDone >= moves.length) {
                    refineQueue = (answer.refinePlies || []).slice();
                    refineTotal = refineQueue.length;
                    refineDepth = answer.refineDepth || depth + 2;
                    showProgress();
                    next();
                } else {
                    next();
                }
            }).catch(fail);
            return;
        }
        analyse(ply, depth);
    }

    worker.onmessage = function (event) {
        const message = event.data || {};
        if (message.type === "probe") {
            depth = message.depth;
            next();
        } else if (message.type === "facts" && refineQueue !== null) {
            refined.push(message.facts);
            next();
        } else if (message.type === "facts") {
            waiting.push(message.facts);
            showProgress();
            next();
        } else {
            fail();
        }
    };

    showProgress();
    if (depth > 0) {
        next();
    } else {
        worker.postMessage({ type: "probe" });
    }
})();
