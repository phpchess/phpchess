<?php

/************************
 * WHO MAY OPEN A ROUTE *
 ************************/

declare(strict_types=1);

namespace PhpChess\Kernel;

/**
 * Who may open a route.
 *
 * Every route in Routes.php names one of these. The Kernel checks it before
 * the controller runs, so a controller never starts work for someone who may
 * not see the page:
 *
 * - EVERYONE: visitors and members alike (start page, login, registration);
 * - MEMBERS:  logged-in accounts only; visitors are sent to the login page;
 * - ADMINS:   accounts with the admin role, who also confirmed their password
 *             in the last 30 minutes (re-authentication);
 * - ADMINS_BEFORE_CONFIRMATION: the admin role is enough; only for the page
 *             where the password is confirmed.
 * - TEACHERS: accounts with the teacher or admin role (school pages);
 *             no password confirmation, a teacher works there all lesson.
 * - PLAYERS:  logged-in accounts that may start or join games: everyone
 *             but the technical admin, unless the admin switched "the
 *             technical admin may play" on (setting admin.may_play).
 *
 * Services still check whatever protects data ("is this your game").
 *
 * Used by Kernel, Route and Router.
 */
final class Access
{
    public const string EVERYONE = 'everyone';
    public const string MEMBERS = 'members';
    public const string ADMINS = 'admins';
    public const string ADMINS_BEFORE_CONFIRMATION = 'admins_before_confirmation';
    public const string TEACHERS = 'teachers';
    public const string PLAYERS = 'players';
}
