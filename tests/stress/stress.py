# ********************************************
# * STRESS TEST                              *
# ********************************************
#
# Many members play live timed games at once against a phpChess site on
# this machine, and we measure how the site holds up. Each simulated member
# is one Python thread that sends exactly the requests the game page sends:
# it opens the game page twice (the first visit logs it in, the second
# shows the page's own cost without the login), polls the game state at the
# interval the server asks for, and plays its moves. Plain Python standard
# library; nothing leaves this machine.
#
# The run goes in phases that ramp up (default 10, 25, 100 members). Before
# each phase stress_seed.php creates the members st_001 ... and starts one
# 15+10 game per pair; with an odd number the last member watches game 1.
# All games follow the same published game (reference_game.json): each
# player "thinks" 1 to 4 seconds and plays the next move of it.
#
# Measured per phase:
#   - response times of each kind of request: typical (median) and the
#     slowest 5 % (95th percentile), and the slowest of all;
#   - errors: server errors (500 and above), refusals (400 to 499) and
#     requests with no answer;
#   - move delivery: from the mover's answer to the opponent's page seeing
#     the move;
#   - lost or doubled moves: at the end every game's move list on the
#     server is compared with the moves the players were told were played.
#
# Run (each run needs the user's go, see docs/BACKLOG.md Test-1):
#     python tests/stress/stress.py --site-folder=C:/path/to/installed/phpchess --php=C:/path/to/php.exe
#     options: --site=http://127.0.0.1/pc6sub/phpchess/  --members=10,25,100  --seconds=120
#              --with-browsers  (runs the browser quick set, tests/browser/run.py, during the last phase)
#
# To throttle the local XAMPP to a hosting package's limits first, see
# throttle.py. The results are printed and saved in build/stress-test/.

import argparse
import http.client
import json
import os
import random
import re
import statistics
import subprocess
import sys
import threading
import time
import urllib.parse

HERE = os.path.dirname(os.path.abspath(__file__))
REPOSITORY = os.path.dirname(os.path.dirname(HERE))
DEFAULT_SITE = "http://127.0.0.1/pc6sub/phpchess/"
REMEMBER_ME_COOKIE = "phpchess_remember"  # the "keep me logged in" cookie (src/Kernel/Authentication.php)
REQUEST_TIMEOUT_SECONDS = 30
THINK_SECONDS = (1.0, 4.0)
PAUSE_BETWEEN_PHASES_SECONDS = 10


# ********************************************
# * STRESS TEST: START HERE                  *
# ********************************************

def main():
    """Reads the options, runs every phase, prints and saves the results. Returns the exit code."""
    options = read_options()
    reference_moves = read_reference_game()
    output_folder = os.path.join(REPOSITORY, "build", "stress-test", time.strftime("%Y-%m-%d_%H-%M-%S"))
    os.makedirs(output_folder, exist_ok=True)

    print(f"Site: {options.site}   phases: {options.members}   {options.seconds} s each")
    phase_results = []
    old_live_game_limit = None
    try:
        for number, member_count in enumerate(options.members, start=1):
            is_last_phase = number == len(options.members)
            if number > 1:
                time.sleep(PAUSE_BETWEEN_PHASES_SECONDS)
            setup = run_seed(options, ["--start", f"--members={member_count}"])
            if old_live_game_limit is None:
                old_live_game_limit = setup["old_max_live_games"]
            browsers = None
            if options.with_browsers and is_last_phase:
                browsers = start_browser_tests(output_folder)
            print(f"\nPhase {number}: {member_count} members, {len(setup['games'])} games of {setup['time_control']}, {options.seconds} s ...")
            result = run_phase(options, setup, member_count, reference_moves)
            if browsers is not None:
                result["browser_tests"] = finish_browser_tests(browsers)
            print_phase(result)
            phase_results.append(result)
    finally:
        # Ends the games and the members' logins, and puts the live-game limit back, even after an error.
        if old_live_game_limit is not None:
            run_seed(options, ["--finish", f"--max-live-games={old_live_game_limit}"], expect_json=False)

    report_path = os.path.join(output_folder, "results.json")
    with open(report_path, "w", encoding="utf-8") as report:
        json.dump({"site": options.site, "seconds_per_phase": options.seconds, "phases": phase_results}, report, indent=2)
    print(f"\nSaved: {report_path}")
    problems = sum(result["errors_total"] + result["moves_lost"] + result["moves_doubled"] + result["moves_different"]
                   for result in phase_results)
    return 0 if problems == 0 else 1


def read_options():
    """The command line options (see the top of this file)."""
    parser = argparse.ArgumentParser(description="Stress test: many members playing live games at once.")
    parser.add_argument("--site", default=DEFAULT_SITE, help="the site's address")
    parser.add_argument("--site-folder", required=True, help="the installed site's folder (for stress_seed.php)")
    parser.add_argument("--php", default="php", help="the PHP program that runs stress_seed.php")
    parser.add_argument("--members", default="10,25,100", help="members per phase, comma separated")
    parser.add_argument("--seconds", type=int, default=120, help="length of each phase in seconds")
    parser.add_argument("--with-browsers", action="store_true", help="run the browser quick set during the last phase")
    options = parser.parse_args()
    options.members = [int(word) for word in options.members.split(",") if word.strip()]
    if not options.site.endswith("/"):
        options.site += "/"
    return options


def read_reference_game():
    """The moves (SAN) of the published game every stress game follows."""
    with open(os.path.join(HERE, "reference_game.json"), encoding="utf-8") as file:
        return json.load(file)["moves"]


# ********************************************
# * STRESS TEST: THE SEED SCRIPT             *
# ********************************************

def run_seed(options, arguments, expect_json=True):
    """Runs stress_seed.php against the site; returns its JSON answer (games and login tokens)."""
    command = [options.php, os.path.join(HERE, "stress_seed.php"), f"--site={options.site_folder}"] + arguments
    finished = subprocess.run(command, capture_output=True, text=True)
    if finished.stderr.strip():
        print(finished.stderr.strip())
    if finished.returncode != 0:
        raise SystemExit(f"stress_seed.php {arguments[0]} failed.")
    return json.loads(finished.stdout) if expect_json else None


# ********************************************
# * STRESS TEST: ONE PHASE                   *
# ********************************************

def run_phase(options, setup, member_count, reference_moves):
    """Starts one thread per member, waits for the phase to end, checks the games and adds up the numbers."""
    measurements = Measurements()
    games = [SharedGame(entry["id"]) for entry in setup["games"]]
    phase_end = time.monotonic() + options.seconds

    threads = []
    for game, entry in zip(games, setup["games"]):
        for colour in ("white", "black"):
            threads.append(threading.Thread(target=play_member, daemon=True,
                                            args=(options.site, entry[colour], colour, game, reference_moves,
                                                  phase_end, measurements)))
    if setup["watcher"] is not None and games:
        threads.append(threading.Thread(target=watch_game, daemon=True,
                                        args=(options.site, setup["watcher"], games[0], phase_end, measurements)))
    started = time.monotonic()
    for thread in threads:
        thread.start()
    for thread in threads:
        thread.join(timeout=options.seconds + 2 * REQUEST_TIMEOUT_SECONDS + 10)
    seconds = time.monotonic() - started

    check_games(games, reference_moves, measurements)
    return measurements.summary(member_count, len(games), seconds)


# ********************************************
# * STRESS TEST: ONE MEMBER PLAYING          *
# ********************************************

def play_member(site, member, colour, game, reference_moves, phase_end, measurements):
    """One player: opens the game page, then polls and moves until the phase ends.

    While it is the member's own turn it thinks and moves without polling; the
    real page polls every 3 seconds then, so the load here is a little lower
    on the mover's side and the same on the waiting side.
    """
    connection = SiteConnection(site, member["token"], measurements)
    if connection.open_game_page(game.game_id) is None:
        return
    # Opened again, now logged in: the page's own cost, apart from the login.
    csrf_token = connection.open_game_page(game.game_id, kind="game page (logged in)")
    if csrf_token is None:
        return
    if colour == "white":
        game.white_login = (connection, csrf_token)  # for the check at the end (check_games)
    view = GameView()
    view.apply(connection.poll(game.game_id, view), game, measurements)

    while time.monotonic() < phase_end:
        my_turn = view.state == "running" and view.your_colour is not None and view.side_to_move == view.your_colour
        if my_turn and view.ply < len(reference_moves) and not game.stopped:
            think_until = min(phase_end, time.monotonic() + random.uniform(*THINK_SECONDS))
            time.sleep(max(0.0, think_until - time.monotonic()))
            if time.monotonic() >= phase_end:
                break
            answer = connection.move(game.game_id, csrf_token, view.ply, reference_moves[view.ply])
            if answer is None:
                game.stopped = True
                continue
            game.note_answered(answer.get("ply", view.ply + 1))
            view.apply(answer, None, measurements)  # our own move: no delivery time to measure
            continue
        wait_seconds = (view.next_poll_ms or 1000) / 1000
        time.sleep(max(0.0, min(wait_seconds, phase_end - time.monotonic())))
        if time.monotonic() >= phase_end:
            break
        view.apply(connection.poll(game.game_id, view), game, measurements)


def watch_game(site, member, game, phase_end, measurements):
    """A member without a game watches game 1: it only opens the page and polls."""
    connection = SiteConnection(site, member["token"], measurements)
    if connection.open_game_page(game.game_id) is None:
        return
    view = GameView()
    while time.monotonic() < phase_end:
        view.apply(connection.poll(game.game_id, view, kind_prefix="watch"), None, measurements)
        time.sleep(max(0.0, min((view.next_poll_ms or 3000) / 1000, phase_end - time.monotonic())))


class GameView:
    """What one member's page knows of its game: the moves so far, the state and when to ask again."""

    def __init__(self):
        self.ply = 0
        self.version = ""
        self.state = "running"
        self.side_to_move = "w"  # "w" or "b", as in the position (FEN)
        self.your_colour = None  # "w" or "b" for a player, None for a watcher
        self.next_poll_ms = 1000

    def apply(self, answer, game, measurements):
        """Takes in a poll or move answer; notes how long each new move of the opponent took to arrive."""
        if answer is None:
            return
        self.next_poll_ms = answer.get("next_poll_ms", self.next_poll_ms)
        if answer.get("unchanged"):
            return
        for move in answer.get("moves", []):
            if move["ply"] > self.ply and game is not None:
                delivery_ms = game.delivery_ms(move["ply"])
                if delivery_ms is not None:
                    measurements.add("move delivery", delivery_ms)
        self.ply = answer.get("ply", self.ply)
        self.version = answer.get("version", self.version)
        self.state = answer.get("state", self.state)
        self.side_to_move = answer.get("side_to_move", self.side_to_move)
        self.your_colour = answer.get("your_colour", self.your_colour)


class SharedGame:
    """One game as both its players' threads see it: which moves were answered, and when."""

    def __init__(self, game_id):
        self.game_id = game_id
        self.stopped = False  # set after a refused move: the game no longer follows the reference game
        self.white_login = (None, None)  # White's connection and CSRF token, for check_games
        self._lock = threading.Lock()
        self._answered_at = {}  # ply -> time the mover got the server's answer
        self._delivered = set()

    def note_answered(self, ply):
        with self._lock:
            self._answered_at[ply] = time.monotonic()

    def answered_count(self):
        with self._lock:
            return len(self._answered_at)

    def delivery_ms(self, ply):
        """Milliseconds from the mover's answer until now, once per move; None for a move seen before."""
        with self._lock:
            if ply in self._delivered:
                return None
            self._delivered.add(ply)
            answered_at = self._answered_at.get(ply)
            # The opponent's poll can arrive before the mover's own answer: that counts as no wait.
            return 0.0 if answered_at is None else (time.monotonic() - answered_at) * 1000


# ********************************************
# * STRESS TEST: REQUESTS TO THE SITE        *
# ********************************************

class SiteConnection:
    """One member's requests: keeps its cookies and measures every request.

    Each request uses a new connection ("Connection: close"). On Windows each
    open connection holds one of Apache's threads while it waits for the next
    request; closing it makes the thread limit behave like a shared host's
    limit on PHP processes, which counts only requests being worked on.
    """

    def __init__(self, site, login_token, measurements):
        parts = urllib.parse.urlsplit(site)
        self.host = parts.hostname
        self.port = parts.port or 80
        self.base_path = parts.path.rstrip("/")
        self.cookies = {REMEMBER_ME_COOKIE: login_token}
        self.measurements = measurements

    def open_game_page(self, game_id, kind="game page (first visit)"):
        """Opens the game page (the first visit also logs the member in); returns the page's CSRF token."""
        status, body = self.request("GET", f"/games/{game_id}", kind)
        found = re.search(r'data-csrf-token="([^"]+)"', body or "")
        if status != 200 or found is None:
            self.measurements.error("login", f"game page answered {status} without a CSRF token")
            return None
        return found.group(1)

    def poll(self, game_id, view, kind_prefix="poll"):
        """Asks for news of the game, as the page's poll does; returns the answer or None."""
        query = f"since={view.ply}&v={urllib.parse.quote(view.version)}"
        started = time.monotonic()
        status, body = self.request("GET", f"/games/{game_id}/state?{query}", None)
        answer = self.json_answer(status, body, kind_prefix)
        if answer is not None:
            kind = f"{kind_prefix} unchanged" if answer.get("unchanged") else f"{kind_prefix} with news"
            self.measurements.add(kind, (time.monotonic() - started) * 1000)
        return answer

    def move(self, game_id, csrf_token, ply, move_text):
        """Plays one move; returns the server's new state, or None when it was refused."""
        fields = {"_csrf": csrf_token, "ply": str(ply), "move": move_text}
        status, body = self.request("POST", f"/games/{game_id}/move", "move", fields)
        return self.json_answer(status, body, "move")

    def resign(self, game_id, csrf_token):
        """Resigns the game (a player may have one live game at a time)."""
        self.request("POST", f"/games/{game_id}/resign", "resign", {"_csrf": csrf_token})

    def json_answer(self, status, body, kind):
        """The decoded JSON of a 200 answer; anything else is noted as an error."""
        if status != 200:
            if status is not None:
                self.measurements.error(kind, f"answered {status}: {(body or '')[:120]}")
            return None
        try:
            return json.loads(body)
        except ValueError:
            self.measurements.error(kind, "the answer was not JSON")
            return None

    def request(self, method, path, kind, fields=None):
        """Sends one request; returns (status, body text). Measures it under "kind" when given."""
        wants_json = method == "POST" or "/state" in path
        headers = {"Accept": "application/json" if wants_json else "text/html", "Connection": "close"}
        if self.cookies:
            headers["Cookie"] = "; ".join(f"{name}={value}" for name, value in self.cookies.items())
        body = None
        if fields is not None:
            body = urllib.parse.urlencode(fields)
            headers["Content-Type"] = "application/x-www-form-urlencoded"

        started = time.monotonic()
        connection = http.client.HTTPConnection(self.host, self.port, timeout=REQUEST_TIMEOUT_SECONDS)
        try:
            connection.request(method, self.base_path + path, body=body, headers=headers)
            response = connection.getresponse()
            text = response.read().decode("utf-8", errors="replace")
            self.keep_cookies(response.headers.get_all("Set-Cookie") or [])
            status = response.status
        except (OSError, http.client.HTTPException) as problem:
            self.measurements.error(kind or "poll", f"no answer: {problem.__class__.__name__}")
            return None, None
        finally:
            connection.close()

        if kind is not None and status < 400:
            self.measurements.add(kind, (time.monotonic() - started) * 1000)
        if status >= 500:
            self.measurements.error(kind or "poll", f"server error {status}")
            return None, None
        return status, text

    def keep_cookies(self, set_cookie_lines):
        """Keeps the cookies the site sets (session, new login token); a cookie set to expire is dropped."""
        for line in set_cookie_lines:
            name, _, rest = line.partition("=")
            value = rest.split(";", 1)[0]
            attributes = rest.lower()
            if value in ("", "deleted") or "max-age=0" in attributes:
                self.cookies.pop(name.strip(), None)
            else:
                self.cookies[name.strip()] = value


# ********************************************
# * STRESS TEST: LOST OR DOUBLED MOVES       *
# ********************************************

def check_games(games, reference_moves, measurements):
    """Once every member has stopped: compares each game's move list on the server with the moves its
    players were answered, then White resigns (a player may have one live game at a time)."""
    for game in games:
        connection, csrf_token = game.white_login
        if connection is None:
            continue
        status, body = connection.request("GET", f"/games/{game.game_id}/state?since=0", "final check")
        answer = connection.json_answer(status, body, "final check")
        if answer is None:
            continue
        if answer.get("state") == "running":
            connection.resign(game.game_id, csrf_token)
        moves = answer.get("moves", [])
        answered = game.answered_count()
        measurements.moves_answered += answered
        if len(moves) < answered:
            measurements.moves_lost += answered - len(moves)
        if len(moves) > answered:
            measurements.moves_doubled += len(moves) - answered
        for index, move in enumerate(moves):
            if index >= len(reference_moves) or plain_san(move["san"]) != plain_san(reference_moves[index]):
                measurements.moves_different += 1


def plain_san(san):
    """A move without check or mate signs, so "Qf4+" and "Qf4" compare equal."""
    return san.rstrip("+#!?")


# ********************************************
# * STRESS TEST: MEASUREMENTS                *
# ********************************************

class Measurements:
    """Every response time and error of one phase, collected from all threads."""

    def __init__(self):
        self._lock = threading.Lock()
        self.times = {}  # kind -> list of milliseconds
        self.errors = {}  # kind -> {message: count}
        self.moves_answered = 0
        self.moves_lost = 0
        self.moves_doubled = 0
        self.moves_different = 0

    def add(self, kind, milliseconds):
        with self._lock:
            self.times.setdefault(kind, []).append(milliseconds)

    def error(self, kind, message):
        with self._lock:
            kind_errors = self.errors.setdefault(kind, {})
            kind_errors[message] = kind_errors.get(message, 0) + 1

    def summary(self, member_count, game_count, seconds):
        """The phase's numbers as a dictionary (printed and saved)."""
        with self._lock:
            requests = sum(len(values) for kind, values in self.times.items() if kind != "move delivery")
            errors_total = sum(sum(messages.values()) for messages in self.errors.values())
            return {
                "members": member_count,
                "games": game_count,
                "seconds": round(seconds, 1),
                "requests": requests,
                "requests_per_second": round(requests / seconds, 1) if seconds > 0 else 0,
                "times_ms": {kind: describe(values) for kind, values in sorted(self.times.items())},
                "errors": self.errors,
                "errors_total": errors_total,
                "moves_answered": self.moves_answered,
                "moves_lost": self.moves_lost,
                "moves_doubled": self.moves_doubled,
                "moves_different": self.moves_different,
            }


def describe(values):
    """Count, typical (median), slowest 5 % (95th percentile) and slowest of a list of milliseconds."""
    ordered = sorted(values)
    p95_index = max(0, -(-len(ordered) * 95 // 100) - 1)  # the value 95 % of the requests stay at or below
    return {"count": len(ordered), "median": round(statistics.median(ordered), 1),
            "p95": round(ordered[p95_index], 1), "max": round(ordered[-1], 1)}


def print_phase(result):
    """Prints one phase's numbers as a small table."""
    print(f"  {result['requests']} requests in {result['seconds']} s = {result['requests_per_second']} per second")
    print(f"  {'request':<22}{'count':>7}{'typical':>10}{'slowest 5%':>12}{'slowest':>10}   (ms)")
    for kind, numbers in result["times_ms"].items():
        print(f"  {kind:<22}{numbers['count']:>7}{numbers['median']:>10}{numbers['p95']:>12}{numbers['max']:>10}")
    print(f"  moves answered {result['moves_answered']}, lost {result['moves_lost']}, doubled {result['moves_doubled']},"
          f" different from the reference game {result['moves_different']}")
    if result["errors_total"] == 0:
        print("  errors: none")
    for kind, messages in result["errors"].items():
        for message, count in messages.items():
            print(f"  error ({kind}) x{count}: {message}")
    if "browser_tests" in result:
        print(f"  browser quick set alongside: {result['browser_tests']}")


# ********************************************
# * STRESS TEST: REAL BROWSERS ALONGSIDE     *
# ********************************************

def start_browser_tests(output_folder):
    """Starts the browser quick set (tests/browser/run.py) in the background for the last phase."""
    log = open(os.path.join(output_folder, "browser-quick-set.txt"), "w", encoding="utf-8")
    process = subprocess.Popen([sys.executable, os.path.join(REPOSITORY, "tests", "browser", "run.py")],
                               stdout=log, stderr=subprocess.STDOUT)
    return {"process": process, "log": log}


def finish_browser_tests(browsers):
    """Waits for the browser quick set; returns "passed" or "failed" (its log is in the output folder)."""
    exit_code = browsers["process"].wait()
    browsers["log"].close()
    return "passed" if exit_code == 0 else "failed (see browser-quick-set.txt)"


if __name__ == "__main__":
    sys.exit(main())
