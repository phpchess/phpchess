# Stress test: first results (Test-1)

Dates: 2026-12-29 and 2026-12-30. Site: the local test install on XAMPP (Windows 11; the machine and its limits below), **not throttled**: these are the best case for this machine, not the limits of a shared host. Tool: `tests/stress/stress.py` (A248); the page timing: `tests/stress/page_timing.php`. OPcache was switched on in XAMPP after the first run (shared hosts have it on).

## The machine and its limits

Every number below holds only for this setup. The limits that shaped the results are marked **in play**.

| Part | Setting | Value here | Effect on the runs |
|---|---|---|---|
| Processor | cores / threads | AMD Ryzen 9 8940HX, 16 cores, 32 threads | A burst of page loads waits in line for the cores. |
| Memory | total | 32 GB | No limit was reached. |
| Apache | version, model | 2.4.71, Windows `mpm_winnt`: one process with a fixed number of threads | |
| Apache | `ThreadsPerChild` (httpd-mpm.conf) | **150**: at most 150 requests worked on at once | **In play** at 500 and 998 members: the rest wait in line. |
| Apache | `ListenBacklog` (not set) | Apache's default, 511 waiting connections | Most likely **in play** at 998: when the line was full, 279 game pages were refused (Windows may also cap the line lower). |
| Apache | `KeepAlive` / `KeepAliveTimeout` / `Timeout` | On / 5 s / 300 s | Not used: the stress test closes every connection. |
| PHP | version, build | 8.3.37, thread-safe, inside Apache (`php8apache2_4.dll`) | Shared hosts usually run PHP as separate processes (FastCGI / PHP-FPM) with a limit per account. |
| PHP | OPcache | on since the second run; defaults (128 MB, files re-checked every 2 s) | Halved every time; warms up once after a restart. |
| PHP | `memory_limit` / `max_execution_time` | 512 MB / 120 s | No limit was reached. |
| PHP | sessions | files in `xampp\tmp` | Each member has its own session, so no waiting on each other. |
| MariaDB | version | 10.11.19 | |
| MariaDB | `max_connections` (not set in my.ini) | default **151** | Never reached: Apache's 150 threads come first, one connection each. |
| MariaDB | `thread_handling` (not set) | default: one thread per connection | |
| MariaDB | `innodb_buffer_pool_size` | **16 MB** (XAMPP's small default) | Enough for this small test database; with many games and members it would be too small. |
| MariaDB | `innodb_flush_log_at_trx_commit` | 1: every move written to disk at once | Safe, and what a host does too. |
| Windows | local ports for new connections | **16,384** (49152 to 65535) | **In play** at 998: every request uses two (the page, and PHP to MariaDB). |
| Windows | wait before a closed port is free again (`TcpTimedWaitDelay`, not set) | Windows' default (up to 2 minutes) | **In play**: it limits how long a phase with many members can run. |

A shared hosting package sets its own limits, usually lower and per account: PHP processes at once, memory per process, database connections, processor time. Those values go into `tests/stress/hosting-limits.json`, and the throttled run (`throttle.py`) brings XAMPP down to them.

## Members playing at once

Every member plays a 15+10 game, polls at the interval the server asks for (1 s while the opponent moves) and moves after 1 to 4 seconds. Times are as the member sees them, in ms, typical (median) / slowest 5 %.

| Members | Seconds | Requests per s | Poll | Move | Move delivery | Game page | Errors | Lost, doubled or wrong moves |
|---|---|---|---|---|---|---|---|---|
| 10 (no OPcache) | 60 | 7 | 80 / 107 | 89 / 108 | 559 / 1050 | 308 | none | none |
| 10 | 60 | 8 | 47 / 65 | 47 / 73 | 523 / 1000 | 201 | none | none |
| 100 | 60 | 75 | 39 / 62 | 48 / 72 | 510 / 990 | 858 | none | none |
| 250 | 30 | 191 | 35 / 61 | 41 / 69 | 538 / 991 | 1040 | none | none |
| 500 | 15 | 323 | 100 / 345 | 87 / 343 | 546 / 1098 | 2213 | none | none |
| 998 | 20 | 354 | 644 / 841 | 636 / 889 | 878 / 1653 | 2390 | 279 game pages refused, 36 server errors | none |

- Up to 250 members the poll and the move take as long as with 10. At 500 the site is near its limit on this machine; at 998 it is past it.
- Move delivery stays about half a second: the waiting side polls once a second.
- Not one move was lost, doubled or different from the reference game, also at 998 members (one locked move function, K2).
- At 998 members Windows ran out of local ports: every request uses one for the page and one for PHP's connection to MariaDB, and each is held for up to 2 minutes after closing. Longer phases with many members need a wider port range (a system setting) or another machine.

## Where the game page's time goes

All members open their game page in the same second, so the page times above are mostly waiting in line (250 pages of about 30 ms each on the processor's cores take about half a second). The page itself, timed inside PHP with the code loaded (`page_timing.php`, 30 runs):

| Part | Typical ms |
|---|---|
| Whole page, logged in | 30 |
| Remember-me login on top | about 1 |
| Who is logged in (the first database use, so mostly connecting to MariaDB) | 13 |
| Page frame: menu counts, skin, texts | 3 |
| Chat | 2 |
| Templates | about 9 |
| Everything else (game, moves, ratings, computer, tutor, tournament line) | under 2 |

- The page needs no cache: it costs about twice a poll (16 ms in PHP).
- The biggest single part of every request, polls included, is most likely connecting to the database. How long that takes depends on the host; to be measured on the hosting package before anything is changed.
- The 10-member run right after Apache's restart showed every page at the same 151 ms: OPcache was filling while the requests waited. That happens once after a restart.

## Still open

- "Poll with news" has a long slowest 5 % (0.8 s at 250 members, 1.9 s at 500) while ordinary polls stay fast. To look at: the poll may wait for the move's lock on the game row.
- The throttled run with the hosting package's limits (put back for now, BACKLOG Test-1).
