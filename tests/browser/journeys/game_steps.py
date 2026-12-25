# ********************************************
# * GAME STEPS: CHALLENGE, MOVE, GAME STATE  *
# ********************************************
#
# Used by the journeys that play: start a game between two seeded players
# through the challenge form, make a move by tapping two squares on the
# board, and read the game's state as the board page itself reads it
# (GET /games/{id}/state, the same JSON the page polls).

import json

from browser import JourneyFailed


# ********************************************
# * GAME STEPS: START A GAME                 *
# ********************************************

def start_direct_game(context, white_page, black_page, start_fen=None):
    """
    White challenges Black by name (White plays white, by post, rated), Black
    accepts exactly that challenge on the play page. Both pages end on the
    game; returns its path.
    """
    black_name = context.account("player2")["username"]

    # Challenges left by an earlier run that stopped half-way are withdrawn first.
    for challenge_id in _own_challenge_ids(white_page):
        white_page.submit(f'form[action$="/challenges/{challenge_id}/cancel"] button[type="submit"]')

    white_page.go("/play/challenge")
    white_page.tap('input[name="kind"][value="direct"]')
    white_page.fill('input[name="opponent"]', black_name)
    white_page.tap('input[name="colour"][value="white"]')
    if start_fen is not None:
        white_page.fill('input[name="start_fen"]', start_fen)
    white_page.submit('form[action$="/challenges"] button[type="submit"]')
    new_ids = _own_challenge_ids(white_page)
    if len(new_ids) != 1:
        raise JourneyFailed(f"Expected White's one new challenge on the play page, found {len(new_ids)}")

    # Black accepts that challenge, found by its number.
    black_page.go("/play")
    accept_button = f'form[action$="/challenges/{new_ids[0]}/accept"] button[type="submit"]'
    black_page.wait_for(accept_button, seconds=20)
    black_page.tap_and_wait_for_page(accept_button)
    game_path = black_page.path()
    if not game_path.startswith("/games/"):
        raise JourneyFailed(f"Accepting the challenge led to {game_path}, not to a game")

    white_page.go(game_path)
    return game_path


def _own_challenge_ids(page):
    """Opens the play page and returns the numbers of the page's player's own waiting challenges (their withdraw buttons)."""
    page.go("/play")
    return page.run_script(
        "[...document.querySelectorAll('form[action$=\"/cancel\"]')]"
        ".map((form) => form.getAttribute('action').match(/challenges\\/(\\d+)\\/cancel$/))"
        ".filter((match) => match !== null).map((match) => match[1])"
    )


# ********************************************
# * GAME STEPS: MOVES AND STATE              *
# ********************************************

def play_move(page, game_path, uci):
    """
    Reloads the game (so the board shows the opponent's last move), taps the
    piece and its target square, picks the new piece for a promotion, and
    waits until the server has the move.
    """
    page.go(game_path)
    ply_before = game_state(page, game_path)["ply"]
    page.wait_for("#board [data-square]")
    page.tap(f'#board [data-square="{uci[0:2]}"]')
    page.tap(f'#board [data-square="{uci[2:4]}"]')
    if len(uci) == 5:
        colour = "w" if ply_before % 2 == 0 else "b"
        new_piece = f'#board .promotion-dialog-button[data-piece="{colour}{uci[4]}"]'
        page.wait_for(new_piece, seconds=5)
        page.tap(new_piece)
    wait_for_ply(page, game_path, ply_before + 1, seconds=15)


def play_line(white_page, black_page, game_path, moves):
    """Plays the moves in turn, White first."""
    for number, uci in enumerate(moves):
        page = white_page if number % 2 == 0 else black_page
        play_move(page, game_path, uci)


def resign(page, game_path):
    """The page's player resigns the game (the resign button sits behind a small "are you sure" fold)."""
    page.go(game_path)
    page.tap("details.confirm summary")
    page.submit('form[action$="/resign"] button[type="submit"]')


def game_state(page, game_path):
    """Returns the game's state as JSON (ply, fen, state, result, moves ...), read from inside the page."""
    return page.run_script(
        f"fetch({json.dumps(page.site_url + game_path + '/state')}, {{headers: {{Accept: 'application/json'}}}})"
        ".then((answer) => answer.json())"
    )


def wait_for_ply(page, game_path, ply, seconds):
    """Waits until the game has at least this many half-moves."""
    state_url = json.dumps(page.site_url + game_path + "/state")
    page.wait_until(
        f"fetch({state_url}, {{headers: {{Accept: 'application/json'}}}}).then((a) => a.json()).then((s) => s.ply >= {ply})",
        seconds, f"half-move {ply} to reach the server",
    )
