<?php
/* =============================================================================
   AccountService — every user edits their own personal details (UC-23).
   The same rules as registration (formats, unique username/email/NIF); the
   password only changes if a new one is typed, and is hashed again.
   ============================================================================= */
class AccountService
{
    private UserDao $users;

    public function __construct()
    {
        $this->users = new UserDao();
    }

    public function get(int $userId): array
    {
        return AuthService::publicUser($this->users->findById($userId));
    }

    public function update(int $userId, array $input): array
    {
        $v = new Validator($input);
        $name     = $v->text('name', 'Full name', 120);
        $username = $v->text('username', 'Username', 30);
        $email    = $v->email('email', 'Email');
        $phone    = $v->text('phone', 'Phone', 20);
        $nif      = $v->text('nif', 'NIF', 9);
        $password = $v->text('password', 'New password', 72, false);

        if ($username !== null && !preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) {
            $v->addError('username', 'Username: 3–30 letters, numbers, dot, dash or underscore');
        }
        if ($phone !== null) {
            $phone = preg_replace('/\s+/', '', $phone);
            if (!preg_match('/^(\+351)?[29]\d{8}$/', $phone)) {
                $v->addError('phone', 'Enter a valid Portuguese phone number (9 digits)');
            }
        }
        if ($nif !== null && !preg_match('/^[125689]\d{8}$/', $nif)) {
            $v->addError('nif', 'NIF must have 9 digits and start with 1, 2, 5, 6, 8 or 9');
        }
        if ($password !== null && (strlen($password) < 6 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password))) {
            $v->addError('password', 'Use at least 6 characters, with letters and numbers');
        }
        foreach (['username' => $username, 'email' => $email, 'nif' => $nif] as $column => $value) {
            if ($value !== null && $this->users->isTaken($column, $value, $userId)) {
                $v->addError($column, 'Already used by another account');
            }
        }
        $v->check();

        (new AccountDao())->update($userId, $name, $username, $email, $phone, $nif,
            $password !== null ? password_hash($password, PASSWORD_DEFAULT) : null);
        $user = $this->users->findById($userId);
        $_SESSION['user']['name'] = $user['name'];       /* keep the session in sync */
        $_SESSION['user']['email'] = $user['email'];
        return AuthService::publicUser($user);
    }
}
