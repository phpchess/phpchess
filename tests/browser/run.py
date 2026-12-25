# ********************************************
# * PLAY-TEST RUNNER                         *
# ********************************************
#
# Runs the browser journeys against a phpChess site in a real Firefox,
# driven over WebDriver BiDi (no driver program, nothing to install, plain
# Python standard library). Nothing leaves this machine.
#
# Before the first run, create the test accounts on the site (seed.json):
#     php tests/browser/seed.php --site=C:/path/to/installed/phpchess
#
# Run:
#     python tests/browser/run.py                      the quick set (about 2 minutes), phone size
#     python tests/browser/run.py --set=full           every journey, phone and desktop size
#     python tests/browser/run.py --only=ladder        journeys whose name contains "ladder"
#     python tests/browser/run.py --visible            show the Firefox window
#     python tests/browser/run.py --site=http://127.0.0.1/other/
#
# Afterwards, to delete every test account (pt_...):
#     php tests/browser/seed.php --site=C:/path/to/installed/phpchess --remove
#
# A journey fails when a step does not do what it expects, or when any
# page it used showed a JavaScript error, a server error (500 and above)
# or a browser dialog. For each failure the runner saves a screenshot, the
# page text and the errors in build/browser-tests/<time>/. The exit code is
# 0 only when every journey passed.

import json
import os
import sys
import time
import traceback

from bidi_connection import BidiError
from browser import FirefoxBidi, JourneyFailed, JourneySkipped
from journey import SCREEN_SIZES, JourneyContext
from journeys import account, admin, club, learn, play

ALL_JOURNEYS = account.JOURNEYS + play.JOURNEYS + learn.JOURNEYS + club.JOURNEYS + admin.JOURNEYS
DEFAULT_SITE = "http://127.0.0.1/pc6sub/phpchess/"
HERE = os.path.dirname(os.path.abspath(__file__))
REPOSITORY = os.path.dirname(os.path.dirname(HERE))


# ********************************************
# * PLAY-TEST RUNNER: START HERE             *
# ********************************************

def main():
    """Reads the options, runs the chosen journeys and prints the summary. Returns the exit code."""
    options = read_options(sys.argv[1:])
    journeys = [journey for journey in ALL_JOURNEYS
                if (options["set"] == "full" or journey.quick) and options["only"] in journey.name.lower()]
    sizes = ["phone", "desktop"] if options["set"] == "full" else ["phone"]
    seed = read_seed_file()

    run_word = time.strftime("%m%d%H%M%S")
    output_folder = os.path.join(REPOSITORY, "build", "browser-tests", time.strftime("%Y-%m-%d_%H-%M-%S"))
    os.makedirs(output_folder, exist_ok=True)

    print(f"Site: {options['site']}   set: {options['set']}   journeys: {len(journeys)}   sizes: {', '.join(sizes)}")
    backend = FirefoxBidi(headless=not options["visible"])
    results = []
    started = time.monotonic()
    login_cookies = {}  # each account logs in once per run (see journey.py)
    try:
        backend.start()
        for size in sizes:
            for number, journey in enumerate(journeys, start=1):
                unique_word = f"{run_word}{size[0]}{number}"
                context = JourneyContext(backend, options["site"], SCREEN_SIZES[size], seed["accounts"],
                                         seed["new_account_password"], unique_word, login_cookies)
                results.append(run_one_journey(journey, size, context, output_folder))
    except BidiError as error:
        print(f"\nThe browser stopped answering: {error}")
        results.append({"name": "(browser)", "size": "", "passed": False, "seconds": 0, "message": str(error)})
    finally:
        backend.stop()

    print_summary(results, time.monotonic() - started, output_folder)
    return 0 if results and all(result["passed"] for result in results) else 1


# ********************************************
# * PLAY-TEST RUNNER: ONE JOURNEY            *
# ********************************************

def run_one_journey(journey, size, context, output_folder):
    """Runs one journey, checks its pages for errors, saves evidence on failure and closes its pages."""
    print(f"  {size:8} {journey.name} ... ", end="", flush=True)
    started = time.monotonic()
    message = ""
    skipped = ""
    try:
        journey.function(context)
        errors = [error for page in context.pages for error in page.take_errors()]
        if errors:
            message = "errors on the page: " + " | ".join(errors[:5])
    except JourneySkipped as reason:
        skipped = str(reason)
    except JourneyFailed as failure:
        message = str(failure)
    except (BidiError, KeyError, TypeError, ValueError) as problem:
        message = f"{type(problem).__name__}: {problem}"
        traceback.print_exc()

    seconds = time.monotonic() - started
    passed = message == ""
    print(f"{'skipped' if skipped else 'ok' if passed else 'FAILED'} ({seconds:.1f} s){': ' + skipped if skipped else ''}")
    if not passed:
        print(f"           {message}")
        save_evidence(journey.name, size, context, message, output_folder)
    for page in context.pages:
        page.close()
    return {"name": journey.name, "size": size, "passed": passed, "skipped": skipped, "seconds": seconds, "message": message}


def save_evidence(journey_name, size, context, message, output_folder):
    """Saves a screenshot, the page text and the errors of every page the failed journey used."""
    base_name = "".join(character if character.isalnum() else "-" for character in f"{size}-{journey_name}")
    for number, page in enumerate(context.pages, start=1):
        try:
            page.save_screenshot(os.path.join(output_folder, f"{base_name}-page{number}.png"))
            with open(os.path.join(output_folder, f"{base_name}-page{number}.txt"), "w", encoding="utf-8") as file:
                file.write(f"Failure: {message}\nAddress: {page.path()}\nErrors: {page.take_errors()}\n\n{page.text()}\n")
        except (BidiError, JourneyFailed, OSError) as problem:
            print(f"           (no evidence for page {number}: {problem})")


# ********************************************
# * PLAY-TEST RUNNER: OPTIONS, SEED, SUMMARY *
# ********************************************

def read_options(arguments):
    """Turns the command line into a dict of options; unknown options stop the run."""
    options = {"set": "quick", "only": "", "visible": False, "site": DEFAULT_SITE}
    for argument in arguments:
        if argument in ("--set=quick", "--set=full"):
            options["set"] = argument.split("=", 1)[1]
        elif argument.startswith("--only="):
            options["only"] = argument.split("=", 1)[1].lower()
        elif argument == "--visible":
            options["visible"] = True
        elif argument.startswith("--site="):
            options["site"] = argument.split("=", 1)[1]
        else:
            sys.exit(f"Unknown option {argument!r}; see the top of run.py")
    return options


def read_seed_file():
    """Reads seed.json: the test accounts and their test passwords."""
    with open(os.path.join(HERE, "seed.json"), encoding="utf-8") as file:
        return json.load(file)


def print_summary(results, total_seconds, output_folder):
    """Prints one line per journey and the totals."""
    passed = sum(1 for result in results if result["passed"])
    skipped = sum(1 for result in results if result.get("skipped"))
    print(f"\n{passed} of {len(results)} journeys passed ({skipped} of them skipped) in {total_seconds:.0f} s")
    for result in results:
        if result.get("skipped"):
            print(f"  skipped {result['size']:8} {result['name']}: {result['skipped']}")
        elif not result["passed"]:
            print(f"  FAILED  {result['size']:8} {result['name']}: {result['message']}")
    if passed < len(results):
        print(f"Evidence: {output_folder}")


if __name__ == "__main__":
    sys.exit(main())
