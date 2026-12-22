<?php

/************************************************
 * ONE ACCOUNT, AS THE REST OF PHPCHESS SEES IT *
 ************************************************/

declare(strict_types=1);

namespace PhpChess\Domain\Identity;

/**
 * One account, as the rest of phpChess sees it.
 *
 * Built by the UserRepository from a row of the users table. The password
 * hash is not part of it: only the LoginService ever looks at passwords.
 *
 * States, one field:
 * - pending:  registered, waiting for email verification and/or admin approval
 * - active:   may log in
 * - disabled: blocked by an admin; may not log in
 * - archived: kept for its games and history; may not log in
 *
 * Roles: admin, teacher, student, player.
 *
 * Used in many places, among them WorkList, AccountService and LoginService.
 */
final class User
{
    public const string STATE_PENDING = 'pending';
    public const string STATE_ACTIVE = 'active';
    public const string STATE_DISABLED = 'disabled';
    public const string STATE_ARCHIVED = 'archived';
    /** Deleted by the member: anonymised, never active again; not offered in admin lists. */
    public const string STATE_DELETED = 'deleted';
    /** A computer player's account: never logs in, never listed; not offered in admin lists. */
    public const string STATE_COMPUTER = 'computer';

    public const array STATES = [self::STATE_PENDING, self::STATE_ACTIVE, self::STATE_DISABLED, self::STATE_ARCHIVED];

    public const string ROLE_ADMIN = 'admin';
    public const string ROLE_TEACHER = 'teacher';
    public const string ROLE_STUDENT = 'student';
    public const string ROLE_PLAYER = 'player';

    public const array ROLES = [self::ROLE_ADMIN, self::ROLE_TEACHER, self::ROLE_STUDENT, self::ROLE_PLAYER];

    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $email,
        public readonly string $role,
        public readonly string $state,
        public readonly bool $isEmailVerified,
        public readonly bool $isApproved,
        public readonly string $createdAt,
        public readonly ?string $lastLoginAt,
    ) {
    }

    /******************
     * USER: IS ADMIN *
     ******************/

    /** True for an admin. */
    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /*******************
     * USER: IS ACTIVE *
     *******************/

    /** True when the account may be used. */
    public function isActive(): bool
    {
        return $this->state === self::STATE_ACTIVE;
    }
}
