<h1 align="center">phpChess 6</h1>

<p align="center"><strong>A self-hosted chess server for clubs, schools and communities.</strong><br>
Correspondence and timed play, tournaments, lessons with a tutor, and a computer opponent at beginner level.<br>
Runs on ordinary shared hosting with PHP and MySQL/MariaDB.</p>

<p align="center">
  <img src="docs/images/game-computer.webp" alt="A game on the desktop layout, with the move list beside the board" height="300">
  <img src="docs/images/study-board.webp" alt="The study board with arrows and circles drawn on the position" height="300">
</p>
<p align="center"><em>Play on any screen · Annotate positions on the study board</em></p>

<p align="center">
  <img src="docs/images/game-phone.webp" alt="A game on a phone" height="260">
  <img src="docs/images/tutor-phone.webp" alt="The tutor with the STOP checklist" height="260">
  <img src="docs/images/class-phone.webp" alt="A school class on a phone" height="260">
</p>
<p align="center"><em>Mobile first · A tutor with the STOP checklist · Classes for schools</em></p>

<p align="center">
  <img src="docs/images/tournament.webp" alt="A tournament page with standings" height="240">
  <img src="docs/images/work-list.webp" alt="The admin work list with messages, tasks and reminders" height="240">
</p>
<p align="center"><em>Tournaments · The admin work list</em></p>

> **Status: in development.** phpChess 6 can be installed for testing, with limited capabilities. It is not ready for a public site yet. Progress is in [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md).

phpChess 6 is a complete rebuild. **phpChess 4.x is deprecated, unsupported, and has known critical security issues.** It is kept for the record on the [`4.x` branch](../../tree/4.x) and the `v4.3-final` tag. Do not install it on a public server. There is no upgrade path from 4.x.

## Goals
- **Readable code**: every file is written so that a person can read it, find where to change something and understand it, without special tools. PHP students can study it on their own. Readability is never traded for speed or brevity; it is what makes the code easy to audit, secure and transparent. See the [code conventions](docs/ARCHITECTURE.md#11-code-conventions-readable-by-a-person-a21).
- **Easy to install**: copy the files, open the site's address and follow the steps. No command line is needed on the host.
- **Mobile first**: install it from the browser to your phone's home screen, with notifications for your moves.
- **Built for schools**: classes, teacher-created student accounts, and features that can be switched off (for example direct messages). It works fully offline on a school network.
- **Secure by design**: see the rules every part keeps in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Development progress

phpChess 6 is built in large chunks, each a working, tested whole. The full list of features, with ids, is in [docs/FEATURES.md](docs/FEATURES.md); each chunk below names the features it builds in [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md). A chunk's id is its area and a number in work order, e.g. Play-3.

| Chunk | What it delivers | Status |
|---|---|---|
| Core-1 Definition | Feature list, architecture, build plan, decisions | ✅ Done |
| Core-2 Proofs | Library check, engine-in-the-browser test, development environment, automated checks (CI) | ✅ Done |
| Core-3 Application core and install | Request handling, database and migrations, the installer, the release zip, background jobs | ✅ Done |
| Core-4 Identity, admin and look | Accounts and roles, admin area, feature switches, mobile-first layout, skins, languages | ✅ Done |
| Play-1 Chess play | Rules, one-tap start, invites, one game model for every pace, live moves and notices, ratings | ✅ Done |
| Club-1 Community, school and app | Messages, profiles, school mode (classes, teacher accounts), installable app with push notifications | ✅ Done (phone push test pending) |
| Play-2 Timed play | Clocks with increment, lobby, changing pace mid-game | ✅ Done |
| Engine-1 Computer opponent | Engine in the browser, beginner-level characters (~600 Elo), calibration | ✅ Done |
| Play-3 Fixes and the strength test | Strength test with 10 puzzles, challenge pop-up on every page, no board flicker, Club-1 review fixes | ✅ Done |
| Look-1 UI overhaul | Minimal button-centred look, runtime icons, new Play page, computer keeps the pace | ✅ Done |
| Play-10 Board facts | Material count, whose turn, own side at the bottom on every board | Built, in review |
| Tour-1 Tournaments | Round Robin, Swiss, knockout, League with drag-and-drop | Built, in review |
| Tour-2 Special tournaments | Team vs Team, Arena, voting tournaments, class tournaments | Planned |
| Lichess-1 Lichess | Puzzles that work offline, study games, Lichess TV; every outside game is safety-checked | ✅ Done |
| Tutor-2 Study board | Side lines, symbols, arrows and circles, comments; PGN import and export | ✅ Done |
| Tutor-3 Game analysis and review | Engine analysis of an own finished game in the browser, then about five positive teaching moments (STOP) | Built, in review |
| Tutor-4 Deeper analysis | Why a move cost material, comments on most moves, pressure, evaluation bar and graph | Built, in review |
| Tutor-5 Review screen and tutors | Review on its own screen, Look deeper, the four tutors, evaluation bar as a thermometer | Built, in review |
| Tutor-9 Ladder | 20 chapters from 0 to 2000 on a map of dots: lessons, puzzles, final game, progress and unlocking | Built, in review |
| Tutor-10 Tutor games | the tutor plays to teach on the chapter's theme, live STOP panel, take-back after a blunder, ends with the review | Built, in review |
| Admin-1 Admin work list | The admin's start page: backups (download, restore, self-test), errors with what to do, messages, tasks and reminders, speed, playing switch, guide and manual | ✅ Done |

**Built so far**
- Project set-up: Composer (development tools only, no runtime packages), PHPUnit tests and PHPStan analysis at its strictest level, both passing.
- The four planning documents in `docs/`, plus the [library table](docs/LIBRARIES.md).
- Automated checks on every push: known vulnerabilities, a header comment in every PHP file, tests, and static analysis.
- The computer opponent's engine proven in the browser: GarboChess scores every candidate move, finds mates and hanging pieces, and is fast enough on an iPhone ([engine proof](docs/proofs/engine-proof.md)).
- The 4.x code frozen on the `4.x` branch with a security notice.
- **Install without skills**: copy the release zip's files to any PHP + MySQL host and open the address. The installer checks the server, tests that private folders are protected, finds or creates the database from the hosting login, creates the admin account and the tables, then removes itself.
- The application core: request handling with security headers and CSRF protection, the database layer and resumable migrations, background jobs (cron or page-triggered), rate limits, and the first API endpoint (`/api/v1/status`).

## Documentation
- [Features](docs/FEATURES.md): what phpChess 6 does, and what was dropped on purpose.
- [Architecture](docs/ARCHITECTURE.md): how it is built, and why.
- [Build plan](docs/BUILD_PLAN.md): the chunks, in order, with their status.
- [Decisions](docs/DECISIONS.md): the decisions behind it.
- [Contributors](CONTRIBUTORS.md): the people who helped, with our thanks.

## Requirements (planned)
- PHP 8.3 or newer.
- MariaDB 10.11 or newer, or MySQL 8.0 or newer.
- Apache or LiteSpeed (most shared hosts), or nginx with the provided configuration.

## Licence
GNU Affero General Public License v3.0 or later. If you run a modified version for others, you must offer them its source code.

---

phpChess is using [Claude](https://claude.ai/) dev support.
