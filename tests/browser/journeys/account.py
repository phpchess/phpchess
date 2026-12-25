# ********************************************
# * ACCOUNT JOURNEYS: VISIT, SIGN UP, LOG IN *
# ********************************************
#
# A visitor's first look, signing up, logging in and personal settings.

from browser import JourneyFailed, JourneySkipped
from journey import Journey


def visitor_sees_the_welcome_page(context):
    """A visitor opens the site and finds the ways in: log in and register."""
    page = context.open_page()
    page.go("/")
    page.wait_for('a[href$="/login"]')
    page.wait_for('a[href$="/register"]')


def newcomer_signs_up(context):
    """A newcomer fills in the registration form; the site accepts it (next: verify the email)."""
    # The site allows 5 sign-ups an hour from one address, so a run signs up once, at phone size.
    if context.screen["name"] != "phone":
        raise JourneySkipped("signing up is tried at phone size only (5 sign-ups an hour per address)")
    page = context.open_page()
    page.go("/register")
    username = f"pt_new_{context.unique_word}"
    page.fill('input[name="username"]', username)
    page.fill('input[name="email"]', f"{username}@example.test")
    page.fill('input[name="password"]', context.new_account_password)
    page.fill('input[name="password_again"]', context.new_account_password)
    page.submit('form[action$="/register"] button[type="submit"]')
    if page.path().startswith("/register"):
        refusal = page.text("[role=alert]")
        if "Too many tries" in refusal:
            raise JourneySkipped(f"the site's sign-up limit for this address is reached: {refusal!r}")
        raise JourneyFailed(f"Registration refused: {refusal!r}")


def player_logs_in_and_changes_the_board(context):
    """A player logs in, picks another board colour in the settings, sees it saved, and puts it back."""
    page = context.open_page("player1")
    page.go("/account/preferences")
    themes = page.run_script("[...document.querySelectorAll('select[name=\"board_theme\"] option')].map((o) => o.value)")
    original = page.run_script("document.querySelector('select[name=\"board_theme\"]').value")
    other = next((theme for theme in themes if theme != original), None)
    if other is None:
        raise JourneyFailed("Only one board theme to choose from")

    save_button = 'form[action$="/account/preferences"] button[type="submit"]'
    page.choose('select[name="board_theme"]', other)
    page.submit(save_button)
    if page.run_script("document.querySelector('select[name=\"board_theme\"]').value") != other:
        raise JourneyFailed("The new board theme was not saved")

    page.choose('select[name="board_theme"]', original)
    page.submit(save_button)


def member_opens_the_everyday_pages(context):
    """A player opens the pages used every day; each one loads without errors."""
    page = context.open_page("player1")
    for path in ["/play", "/games", "/ratings", "/players", "/messages", "/account/profile",
                 "/account/notifications", "/news", "/faq", "/about", "/rules"]:
        page.go(path)


JOURNEYS = [
    Journey("account: visitor sees the welcome page", visitor_sees_the_welcome_page, quick=True),
    Journey("account: newcomer signs up", newcomer_signs_up),
    Journey("account: player logs in and changes the board", player_logs_in_and_changes_the_board, quick=True),
    Journey("account: member opens the everyday pages", member_opens_the_everyday_pages),
]
