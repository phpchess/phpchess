# ********************************************
# * CLUB JOURNEYS: CLASSES AND TOURNAMENTS   *
# ********************************************
#
# A teacher creates a class; a player creates a tournament. The names carry
# the run's unique word, so runs never clash.

from browser import JourneyFailed, JourneySkipped
from journey import Journey


def teacher_creates_a_class(context):
    """A teacher opens the school pages and creates a class; its page shows its name."""
    page = context.open_page("teacher")
    if not page.go_if_there("/school"):
        raise JourneySkipped("school mode is off on this site (Admin, Switches)")
    class_name = f"pt class {context.unique_word}"
    page.fill('form[action$="/school/classes"] input[name="name"]', class_name)
    page.submit('form[action$="/school/classes"] button[type="submit"]')
    page.wait_for_text(class_name)


def admin_creates_a_tournament(context):
    """The admin creates a tournament with the form's defaults; its page shows its name. (Players need to be made organisers first.)"""
    page = context.open_page("admin")
    page.go("/tournaments")
    page.go("/tournaments/new")
    tournament_name = f"pt tournament {context.unique_word}"
    page.fill('form[action$="/tournaments/new"] input[name="name"]', tournament_name)
    page.tap('form[action$="/tournaments/new"] input[name="format"][value="swiss"]')
    page.tap('form[action$="/tournaments/new"] input[name="pace_choice"][value="days:3"]')
    invalid_field = page.run_script(
        "document.querySelector('form[action$=\"/tournaments/new\"] :invalid')?.name ?? ''"
    )
    if invalid_field:
        raise JourneyFailed(f"The tournament form is not ready: the field {invalid_field!r} is not valid")
    page.submit('form[action$="/tournaments/new"] > button[type="submit"]')
    if page.path().startswith("/tournaments/new"):
        raise JourneyFailed(f"Creating the tournament was refused: {page.text('[role=alert]')!r}")
    page.wait_for_text(tournament_name)


JOURNEYS = [
    Journey("club: teacher creates a class", teacher_creates_a_class),
    Journey("club: admin creates a tournament", admin_creates_a_tournament),
]
