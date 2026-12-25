# ********************************************
# * LEARN JOURNEYS: PUZZLES, LADDER, STUDY   *
# ********************************************
#
# Puzzles, lessons on the ladder, the strength test and the study board.
# Only pages on this site: the Lichess pages are left out, as they reach
# outside the machine.

from browser import JourneyFailed
from journey import Journey


def player_opens_a_puzzle(context):
    """A player opens the puzzles and gets a board to solve on."""
    page = context.open_page("player1")
    page.go("/learn/puzzles")
    page.tap("#puzzle-start")
    page.wait_for("#puzzle-board [data-square]", seconds=15)


def player_climbs_the_ladder(context):
    """A player opens the learning hub, the ladder map and its first chapter."""
    page = context.open_page("player1")
    page.go("/learn")
    page.go("/learn/ladder")
    page.go("/learn/ladder/1")


def player_opens_the_strength_test(context):
    """A player opens the strength test page."""
    page = context.open_page("player1")
    page.go("/strength-test")


def player_starts_a_study_board(context):
    """A player starts a new study board and gets a board to work on."""
    page = context.open_page("player1")
    page.go("/learn/boards")
    page.submit('form[action$="/learn/boards/new"] button[type="submit"]')
    if not page.path().startswith("/learn/boards/"):
        raise JourneyFailed(f"A new study board led to {page.path()}")
    page.wait_for("[data-square]", seconds=15)


JOURNEYS = [
    Journey("learn: puzzle board", player_opens_a_puzzle, quick=True),
    Journey("learn: ladder and first chapter", player_climbs_the_ladder),
    Journey("learn: strength test page", player_opens_the_strength_test),
    Journey("learn: new study board", player_starts_a_study_board),
]
