<?php

/******************************************
 * THE USERS TABLE OF THE IDENTITY MODULE *
 ******************************************/

declare(strict_types=1);

namespace PhpChess\Infra\Identity;

use PhpChess\Domain\Identity\User;
use PhpChess\Infra\Repository;

/**
 * The users table of the Identity module.
 *
 * Owns the table "users". Every read returns a User (without the password
 * hash); only passwordHashFor() returns the hash, for the LoginService.
 * Names and emails are compared without regard to case, as the table's
 * collation does.
 *
 * Used in many places, among them WorkList, Messages and AccountService.
 */
final class UserRepository extends Repository
{
    private const string COLUMNS =
        'id, username, email, role, state, email_verified_at, approved_at, created_at, last_login_at';

    /*********************************
     * USER REPOSITORY: CREATE ADMIN *
     *********************************/

    /**
     * Creates the first admin account (installer) and returns its id: active,
     * verified and approved. The password must already be hashed. Runs after
     * all migrations, so every column exists.
     */
    public function createAdmin(string $username, string $email, string $passwordHash): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('users')
            . ' (username, email, password_hash, role, state, created_at, email_verified_at, approved_at)'
            . " VALUES (?, ?, ?, 'admin', 'active', UTC_TIMESTAMP(3), UTC_TIMESTAMP(3), UTC_TIMESTAMP(3))",
            [$username, $email, $passwordHash],
        );

        return $this->database->lastInsertId();
    }

    /***************************
     * USER REPOSITORY: CREATE *
     ***************************/

    /** Creates an account with the given role and state; returns its id. A null email is an account without one (students). */
    public function create(string $username, ?string $email, string $passwordHash, string $role, string $state): int
    {
        $this->database->run(
            'INSERT INTO ' . $this->table('users')
            . ' (username, email, password_hash, role, state, created_at, updated_at)'
            . ' VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(3), UTC_TIMESTAMP(3))',
            [$username, $email, $passwordHash, $role, $state],
        );

        return $this->database->lastInsertId();
    }

    /*******************************
     * USER REPOSITORY: FIND BY ID *
     *******************************/

    /** The account with this id, or null. */
    public function findById(int $id): ?User
    {
        return $this->toUser($this->database->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM ' . $this->table('users') . ' WHERE id = ?',
            [$id],
        ));
    }

    /**********************************************
     * USER REPOSITORY: FIND BY USERNAME OR EMAIL *
     **********************************************/

    /** Finds an account by user name or by email address (both are unique). */
    public function findByUsernameOrEmail(string $nameOrEmail): ?User
    {
        return $this->toUser($this->database->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM ' . $this->table('users') . ' WHERE username = ? OR email = ? LIMIT 1',
            [$nameOrEmail, $nameOrEmail],
        ));
    }

    /************************************
     * USER REPOSITORY: USERNAME EXISTS *
     ************************************/

    /** True when the user name is taken. */
    public function usernameExists(string $username): bool
    {
        return $this->database->fetchValue('SELECT id FROM ' . $this->table('users') . ' WHERE username = ?', [$username]) !== null;
    }

    /*********************************
     * USER REPOSITORY: EMAIL EXISTS *
     *********************************/

    /** True when an account uses this address. */
    public function emailExists(string $email): bool
    {
        return $this->database->fetchValue('SELECT id FROM ' . $this->table('users') . ' WHERE email = ?', [$email]) !== null;
    }

    /**************************************
     * USER REPOSITORY: PASSWORD HASH FOR *
     **************************************/

    /** The stored password hash, for checking a password at login. */
    public function passwordHashFor(int $userId): string
    {
        $hash = $this->database->fetchValue('SELECT password_hash FROM ' . $this->table('users') . ' WHERE id = ?', [$userId]);

        return is_string($hash) ? $hash : '';
    }

    /***********************************
     * USER REPOSITORY: LIST FOR ADMIN *
     ***********************************/

    /**
     * Lists accounts for the admin, newest first, optionally filtered.
     *
     * @param string $search  part of a user name or email, or ""
     * @param string $state   one of User::STATES, or "" for all
     * @return list<User> (PHPStan strict code check)
     */
    public function listForAdmin(string $search, string $state, int $limit = 100): array
    {
        $conditions = ['1 = 1'];
        $parameters = [];
        if ($search !== '') {
            $conditions[] = '(username LIKE ? OR email LIKE ?)';
            $pattern = '%' . addcslashes($search, '%_\\') . '%';
            $parameters[] = $pattern;
            $parameters[] = $pattern;
        }
        if (in_array($state, User::STATES, true)) {
            $conditions[] = 'state = ?';
            $parameters[] = $state;
        }
        $parameters[] = max(1, min($limit, 500));

        $rows = $this->database->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM ' . $this->table('users')
            . ' WHERE ' . implode(' AND ', $conditions) . ' ORDER BY id DESC LIMIT ?',
            $parameters,
        );

        $users = [];
        foreach ($rows as $row) {
            $user = $this->toUser($row);
            if ($user !== null) {
                $users[] = $user;
            }
        }

        return $users;
    }

    /*********************************
     * USER REPOSITORY: COUNT ADMINS *
     *********************************/

    /** How many admin accounts exist. */
    public function countAdmins(): int
    {
        return $this->countWhereRoleAndState(User::ROLE_ADMIN, '');
    }

    /****************************************
     * USER REPOSITORY: COUNT ACTIVE ADMINS *
     ****************************************/

    /** How many active admins exist (the last one may not be demoted or blocked). */
    public function countActiveAdmins(): int
    {
        return $this->countWhereRoleAndState(User::ROLE_ADMIN, User::STATE_ACTIVE);
    }

    /***************************************************
     * USER REPOSITORY: HELPERS OF COUNT ACTIVE ADMINS *
     ***************************************************/

    private function countWhereRoleAndState(string $role, string $state): int
    {
        $sql = 'SELECT COUNT(*) FROM ' . $this->table('users') . ' WHERE role = ?';
        $parameters = [$role];
        if ($state !== '') {
            $sql .= ' AND state = ?';
            $parameters[] = $state;
        }
        $count = $this->database->fetchValue($sql, $parameters);

        return is_numeric($count) ? (int) $count : 0;
    }

    /******************************
     * USER REPOSITORY: SET STATE *
     ******************************/

    /** Sets the account's state. */
    public function setState(int $userId, string $state): void
    {
        $this->updateColumn($userId, 'state = ?', $state);
    }

    /*****************************
     * USER REPOSITORY: SET ROLE *
     *****************************/

    /** Sets the account's role. */
    public function setRole(int $userId, string $role): void
    {
        $this->updateColumn($userId, 'role = ?', $role);
    }

    /***************************
     * USER REPOSITORY: RENAME *
     ***************************/

    /** Renames an account; the id, and so all its games, stay the same. */
    public function rename(int $userId, string $newUsername): void
    {
        $this->updateColumn($userId, 'username = ?', $newUsername);
    }

    /**************************************
     * USER REPOSITORY: SET PASSWORD HASH *
     **************************************/

    /** Stores a new password hash. */
    public function setPasswordHash(int $userId, string $passwordHash): void
    {
        $this->updateColumn($userId, 'password_hash = ?', $passwordHash);
    }

    /****************************************
     * USER REPOSITORY: MARK EMAIL VERIFIED *
     ****************************************/

    /** Notes that the email address was confirmed. */
    public function markEmailVerified(int $userId): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('users') . ' SET email_verified_at = UTC_TIMESTAMP(3), updated_at = UTC_TIMESTAMP(3) WHERE id = ?',
            [$userId],
        );
    }

    /**********************************
     * USER REPOSITORY: MARK APPROVED *
     **********************************/

    /** Notes that an admin approved the account. */
    public function markApproved(int $userId): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('users') . ' SET approved_at = UTC_TIMESTAMP(3), updated_at = UTC_TIMESTAMP(3) WHERE id = ?',
            [$userId],
        );
    }

    /***********************************
     * USER REPOSITORY: MARK LOGGED IN *
     ***********************************/

    /** Notes the time of this login. */
    public function markLoggedIn(int $userId): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('users') . ' SET last_login_at = UTC_TIMESTAMP(3) WHERE id = ?',
            [$userId],
        );
    }

    /*************************************
     * USER REPOSITORY: ACTIVE ADMIN IDS *
     *************************************/

    /**
     * The ids of the active admins, to tell them about abort requests.
     *
     * @return list<int> (PHPStan strict code check)
     */
    public function activeAdminIds(): array
    {
        $rows = $this->database->fetchAll(
            'SELECT id FROM ' . $this->table('users') . " WHERE role = 'admin' AND state = 'active' ORDER BY id",
        );

        return array_map(fn (array $row): int => self::intOf($row['id']), $rows);
    }

    /******************************
     * USER REPOSITORY: MARK SEEN *
     ******************************/

    /**
     * Notes that the user is here now. Written at most once a minute per
     * user, so a busy page does not write on every request.
     */
    public function markSeen(int $userId, int $now): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('users') . ' SET last_seen_at = ? WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at < ?)',
            [gmdate('Y-m-d H:i:s.000', $now), $userId, gmdate('Y-m-d H:i:s.000', $now - 60)],
        );
    }

    /****************************************
     * USER REPOSITORY: GUEST TOURNAMENT OF *
     ****************************************/

    /**
     * The tournament a guest login belongs to, or null for a normal
     * member. Before migration 12 has run the column does not exist yet;
     * then nobody is a guest (the site keeps working until the update).
     */
    public function guestTournamentOf(int $userId): ?int
    {
        try {
            return self::intOrNull($this->database->fetchValue('SELECT guest_tournament_id FROM ' . $this->table('users') . ' WHERE id = ?', [$userId]));
        } catch (\PDOException) {
            return null;
        }
    }

    /*********************************
     * USER REPOSITORY: LAST SEEN AT *
     *********************************/

    /** When the user was last seen on the site (Unix seconds), or null when never. */
    public function lastSeenAt(int $userId): ?int
    {
        return self::timestampOrNull($this->database->fetchValue('SELECT last_seen_at FROM ' . $this->table('users') . ' WHERE id = ?', [$userId]));
    }

    /*************************************
     * USER REPOSITORY: ACTIVE USERNAMES *
     *************************************/

    /**
     * Ids and names of active accounts, by name, for choosing an opponent.
     *
     * @return array<int, string> id => username (PHPStan strict code check)
     */
    public function activeUsernames(int $limit = 500): array
    {
        $rows = $this->database->fetchAll(
            'SELECT id, username FROM ' . $this->table('users') . " WHERE state = 'active' ORDER BY username LIMIT " . max(1, $limit),
        );
        $names = [];
        foreach ($rows as $row) {
            $names[self::intOf($row['id'])] = self::textOf($row['username']);
        }

        return $names;
    }

    /*******************************
     * USER REPOSITORY: SEEN SINCE *
     *******************************/

    /**
     * Who's online: active members seen since a time, by name.
     *
     * @return list<array{id: int, username: string, last_seen_at: int|null}> (PHPStan strict code check)
     */
    public function seenSince(int $since, int $limit = 200): array
    {
        $rows = $this->database->fetchAll(
            'SELECT id, username, last_seen_at FROM ' . $this->table('users')
            . " WHERE state = 'active' AND last_seen_at >= ? ORDER BY username LIMIT " . max(1, $limit),
            [gmdate('Y-m-d H:i:s', $since)],
        );

        return array_map(fn (array $row): array => [
            'id' => self::intOf($row['id']),
            'username' => self::textOf($row['username']),
            'last_seen_at' => self::timestampOrNull($row['last_seen_at']),
        ], $rows);
    }

    /*************************************
     * USER REPOSITORY: FIND BY USERNAME *
     *************************************/

    /** Finds an account by its exact user name (profiles, messages). */
    public function findByUsername(string $username): ?User
    {
        return $this->toUser($this->database->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM ' . $this->table('users') . ' WHERE username = ?',
            [$username],
        ));
    }

    /*********************************
     * USER REPOSITORY: USERNAMES OF *
     *********************************/

    /**
     * The names of some accounts.
     *
     * @param list<int> $userIds (PHPStan strict code check)
     * @return array<int, string> id => username (PHPStan strict code check)
     */
    public function usernamesOf(array $userIds): array
    {
        $userIds = array_values(array_unique($userIds));
        if ($userIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($userIds), '?'));
        $rows = $this->database->fetchAll(
            'SELECT id, username FROM ' . $this->table('users') . ' WHERE id IN (' . $placeholders . ')',
            $userIds,
        );
        $names = [];
        foreach ($rows as $row) {
            $names[self::intOf($row['id'])] = self::textOf($row['username']);
        }

        return $names;
    }

    /********************************************
     * USER REPOSITORY: HELPERS OF USERNAMES OF *
     ********************************************/

    /**
     * Sets one column. $assignment is a fixed text from this class ("state = ?"),
     * never from input; the value is a parameter.
     */
    private function updateColumn(int $userId, string $assignment, string $value): void
    {
        $this->database->run(
            'UPDATE ' . $this->table('users') . ' SET ' . $assignment . ', updated_at = UTC_TIMESTAMP(3) WHERE id = ?',
            [$value, $userId],
        );
    }

    /**********************************************
     * USER REPOSITORY: TURNING A ROW INTO A USER *
     **********************************************/

    /**
     * @param array<string, mixed>|null $row (PHPStan strict code check)
     */
    private function toUser(?array $row): ?User
    {
        if ($row === null) {
            return null;
        }

        return new User(
            id: (int) self::text($row['id'] ?? 0),
            username: self::text($row['username'] ?? ''),
            email: self::text($row['email'] ?? ''),
            role: self::text($row['role'] ?? ''),
            state: self::text($row['state'] ?? ''),
            isEmailVerified: ($row['email_verified_at'] ?? null) !== null,
            isApproved: ($row['approved_at'] ?? null) !== null,
            createdAt: self::text($row['created_at'] ?? ''),
            lastLoginAt: isset($row['last_login_at']) ? self::text($row['last_login_at']) : null,
        );
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
