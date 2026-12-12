<?php
/* =============================================================================
   UserDao — SQL for the users table (accounts of the four roles).
   ============================================================================= */
class UserDao extends Dao
{
    public function findByEmail(string $email): ?array
    {
        return $this->one('SELECT * FROM users WHERE email = ?', [$email]);
    }

    public function findById(int $id): ?array
    {
        return $this->one('SELECT * FROM users WHERE user_id = ?', [$id]);
    }

    /**
     * True if another user already uses $value in $column.
     * $column comes from our own code (never from the request), and is also
     * checked against a fixed list, because column names cannot be sent as
     * prepared-statement placeholders.
     */
    public function isTaken(string $column, string $value, ?int $exceptUserId = null): bool
    {
        if (!in_array($column, ['username', 'email', 'nif'], true)) {
            throw new InvalidArgumentException("Column $column cannot be checked");
        }
        return (bool) $this->value(
            "SELECT COUNT(*) FROM users WHERE $column = ? AND user_id <> ?",
            [$value, $exceptUserId ?? 0]
        );
    }

    /** Creates an account and returns its new user_id. */
    public function create(array $u): int
    {
        return $this->insert(
            'INSERT INTO users (username, password_hash, email, name, phone, nif, role, account_status)
             VALUES (:username, :password_hash, :email, :name, :phone, :nif, :role, :account_status)',
            [
                'username'       => $u['username'],
                'password_hash'  => $u['password_hash'],
                'email'          => $u['email'],
                'name'           => $u['name'],
                'phone'          => $u['phone'],
                'nif'            => $u['nif'],
                'role'           => $u['role'],
                'account_status' => $u['account_status'],
            ]
        );
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->run('UPDATE users SET password_hash = ? WHERE user_id = ?', [$hash, $id]);
    }
}
