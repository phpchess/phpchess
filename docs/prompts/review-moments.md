# Prompt: the review-moments chunk (A232)

Copy everything below the line into a new Claude Code session in this folder.

---

You are building one chunk of phpChess 6: **review moments from shifts and their causes** (decision A232 in `docs/DECISIONS.md`). Read `CLAUDE.md` first. Its rules override everything here:
- readable code (A21, K15);
- every shown text from `lang/en.php` (A231);
- local libraries only (A16);
- no runs, tests or checks without an explicit go from the user in chat;
- commit locally, never push;
- stop for review at the end.

## The problem today

The game review feels flaky and narrow.

- **Narrow:**
  - it has 8 moment kinds and about 12 fixed sentences;
  - it shows at most 5 moments, one per game phase;
  - only 5 tactics are detected;
  - `public/assets/js/engine/principles.js` is not used in the review at all.
- **Flaky:**
  - the browser engine searches only 4 to 6 plies deep;
  - the hanging-piece check is static, with no exchange count.
- **Duplicated:** the detectors exist twice, in PHP (`src/Domain/Review/Detectors.php`) and in JS (`public/assets/js/review/detectors.js`).

The review code lives in:
- `src/Domain/Review/`: `ReviewMoments.php`, `Commentary.php`, `AnalysisWriter.php`, `AnalysisFacts.php`, `MoveFacts.php`, `LineReading.php`, `Tutor.php`;
- `public/assets/js/review/`: `analysis.worker.js`, `review-screen.js`, `review-page.js`;
- `src/Http/Web/ReviewController.php`.

## What the user wants (in their words, A232)

> We are looking for opening exits (show how an opening would have continued), a material swing (pawn down, half a pawn down due to doubling pawns up, or opponent gaining a passed pawn, ...), any major shifts in eval. Then pick the biggest n, but at least 1 per 8 moves, that are not related (i.e. if we allow a windmill, then we do not highlight all the consequences from that mistake). We are trying especially to highlight where the player prepared a trap (setting up a sacrifice, to allow a fork for a better value gain, or similar). Understanding that, rather than making that two moments ("you lost your knight", then a move later: "you gained a rook."). Find the shifts. Find the cause of the shift. Look at the preparation. Understand the strategy / premeditation / mistake (not seeing the threat early enough).

## The design to work out with the user first (questions Q1, Q2, ... before any code)

1. **Finding shifts.** A shift is one of:
   - an opening exit: the move where the game leaves the opening book, shown together with the book line;
   - a material swing, counted in pawns: half a pawn for doubled pawns; a passed pawn for the opponent counts too;
   - a change in the evaluation above a threshold.

   Propose the thresholds.
2. **Finding the cause.** For each shift, walk back to the move that made it possible: the first move after which the engine already sees it. That move is the cause.
3. **Finding the preparation.** Before the cause, look for the moves that set it up, such as a sacrifice that opens a fork, a pin, a discovered attack or a windmill. A trap that is set up, sprung and cashed in is **one story**, told once. It is never "you lost a knight", then "you won a rook".
4. **Grouping related shifts.** Consequences of one mistake belong to that mistake's story. Pick the biggest n unrelated stories, with at least one per 8 moves.
5. **Telling the story.** Sentences are built from chunks the analysis produces, all in `lang/en.php`, never fixed sentences. Each story says:
   - **what:** the shift;
   - **why:** the cause;
   - **how it was prepared:** the plan;
   - **what was missed:** the threat not seen in time.
6. **Taxonomy.** Reuse the user's Arc Chess tutor taxonomy for the names of tactics and plans. Ask the user for the file; it is not in this repository.
7. **One detector set.** Decide where the detectors live (PHP, JS or a shared data table) so they exist only once.
8. **Depth and reliability.** Make the hanging-piece check count exchanges, and choose a search depth that stays fast enough on a phone (A18).

## Done means

- The decisions are recorded in `DECISIONS.md` and the chunk in `BUILD_PLAN.md` and `FEATURES.md`.
- The code is built in reviewable commits, with tests that use known games, such as a prepared fork and a windmill, so each one comes out as one story.
- Then list the checks you want to run and wait for the user's go.
