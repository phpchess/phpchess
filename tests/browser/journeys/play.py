# *********************************************
# * PLAY JOURNEYS: GAMES, DRAWS, THE COMPUTER *
# *********************************************
#
# Two seeded players play each other through the challenge form and the
# board; a player plays the computer. Every line and position comes from
# positions.py (published sources only).

from browser import JourneyFailed, JourneySkipped
from journey import Journey
from journeys.game_steps import game_state, play_line, play_move, resign, start_direct_game, wait_for_ply
from positions import FOOLS_MATE, KINGS_PAWN_GAME, PERFT_POSITION_5, PERFT_POSITION_5_PROMOTION


def two_players_open_draw_and_resign(context):
    """Two players start a game, play 1.e4 e5, one offers a draw, the other declines, then the first resigns."""
    white = context.open_page("player1")
    black = context.open_page("player2")
    game_path = start_direct_game(context, white, black)
    play_line(white, black, game_path, KINGS_PAWN_GAME)

    white.go(game_path)
    white.submit('form[action$="/draw/offer"] button[type="submit"]')
    black.go(game_path)
    black.wait_for('form[action$="/draw/decline"] button[type="submit"]')
    black.submit('form[action$="/draw/decline"] button[type="submit"]')

    resign(white, game_path)
    state = game_state(white, game_path)
    if state["state"] != "finished" or state["result"] != "black_won":
        raise JourneyFailed(f"After White resigned the game is {state['state']} {state['result']}")


def fools_mate_and_the_review(context):
    """Two players play Fool's Mate; Black wins and the winner opens the review."""
    white = context.open_page("player1")
    black = context.open_page("player2")
    game_path = start_direct_game(context, white, black)
    play_line(white, black, game_path, FOOLS_MATE)

    state = game_state(black, game_path)
    if state["state"] != "finished" or state["result"] != "black_won":
        raise JourneyFailed(f"After Fool's Mate the game is {state['state']} {state['result']}")

    black.go(game_path)
    black.submit('form[action$="/review/start"] button[type="submit"]')
    if "/review" not in black.path():
        # A player may start 10 analyses a day (lang: review.daily_limit); several runs in one day use them up.
        if "analyses today" in black.text():
            raise JourneySkipped("the game was played; the review is skipped: the player's analyses for today are used up")
        raise JourneyFailed(f"Starting the review led to {black.path()}")


def pawn_becomes_a_queen(context):
    """A game from a reference position: White's pawn takes on c8 and becomes a queen."""
    white = context.open_page("player1")
    black = context.open_page("player2")
    game_path = start_direct_game(context, white, black, start_fen=PERFT_POSITION_5)
    play_move(white, game_path, PERFT_POSITION_5_PROMOTION)

    first_rank = game_state(white, game_path)["fen"].split("/")[0]
    if not first_rank.startswith("rnQ"):
        raise JourneyFailed(f"No white queen on c8 after the promotion: {first_rank}")


def player_plays_the_computer(context):
    """A player starts a game against the computer as White, plays 1.e4 and the computer answers."""
    page = context.open_page("player1")
    resign_running_computer_games(page)
    page.go("/play?new=computer")
    page.wait_for("#new-game[open]")
    page.tap('#new-game input[name="opponent"][value="computer"]')
    page.tap('#new-game input[name="colour"][value="white"]')
    # A live pace: with days per move the computer's reply is held back on purpose (ComputerGames).
    page.tap('#new-game input[name="pace"][value^="live:"]')
    page.submit('#new-game form button[type="submit"]')
    game_path = page.path()
    if not game_path.startswith("/games/"):
        raise JourneyFailed(f"Starting a computer game led to {game_path}")

    # A player may have only one timed game at once, so the game is resigned at the end, also after a failure.
    try:
        play_move(page, game_path, KINGS_PAWN_GAME[0])
        page.go(game_path)
        wait_for_ply(page, game_path, 2, seconds=60)
    finally:
        resign(page, game_path)


def resign_running_computer_games(page):
    """Resigns the player's running games against the computer left by an earlier run that stopped half-way."""
    page.go("/play")
    game_paths = page.run_script(
        "[...document.querySelectorAll('.game-tile .tile-link')]"
        ".filter((link) => link.textContent.includes('(computer)'))"
        ".map((link) => new URL(link.href).pathname)"
    )
    for game_path in game_paths:
        game_path = game_path[game_path.index("/games/"):]
        if game_state(page, game_path)["state"] == "running":
            resign(page, game_path)


JOURNEYS = [
    Journey("play: open, draw offer, resign", two_players_open_draw_and_resign, quick=True),
    Journey("play: computer answers a move", player_plays_the_computer, quick=True),
    Journey("play: Fool's Mate and the review", fools_mate_and_the_review),
    Journey("play: pawn becomes a queen", pawn_becomes_a_queen),
]
