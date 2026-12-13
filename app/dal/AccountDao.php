<?php
/* =============================================================================
   AccountDao — updates a user's own personal details.
   ============================================================================= */
class AccountDao extends Dao
{
    public function update(int $userId, string $name, string $username, string $email, string $phone, string $nif, ?string $passwordHash): void
    {
        if ($passwordHash === null) {
            $this->run('UPDATE users SET name = ?, username = ?, email = ?, phone = ?, nif = ? WHERE user_id = ?',
                [$name, $username, $email, $phone, $nif, $userId]);
        } else {
            $this->run('UPDATE users SET name = ?, username = ?, email = ?, phone = ?, nif = ?, password_hash = ? WHERE user_id = ?',
                [$name, $username, $email, $phone, $nif, $passwordHash, $userId]);
        }
    }
}
