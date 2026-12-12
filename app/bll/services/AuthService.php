<?php
/* =============================================================================
   AuthService — login and registration rules.
   -----------------------------------------------------------------------------
   Passwords are never stored or compared in plain text:
     • register: password_hash($password, PASSWORD_DEFAULT) → bcrypt hash with a
       random salt (e.g. "$2y$10$...") is what goes into users.password_hash;
     • login: password_verify($typed, $hash) recomputes the hash with the same
       salt and compares safely.
   Account rules:
     • clients are approved as soon as they register (they are logged in at once);
     • couriers start "pending": they can log in and register vehicles, but
       cannot accept jobs until staff validates them;
     • staff start "pending" and cannot log in until an administrator
       validates them;
     • a "rejected" account cannot log in.
   ============================================================================= */
class AuthService
{
    private UserDao $users;

    public function __construct()
    {
        $this->users = new UserDao();
    }

    /** Checks email + password, opens the session and returns the user. */
    public function login(array $input): array
    {
        $v = new Validator($input);
        $email = $v->email('email', 'Email');
        $password = $v->text('password', 'Password', 255);
        $v->check();

        $user = $this->users->findByEmail($email);
        /* Same message for "no such email" and "wrong password", so the
           login form does not reveal which emails have an account. */
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            throw new ApiException('Wrong email or password', 401, ['password' => 'Wrong email or password']);
        }
        if ($user['account_status'] === 'rejected') {
            throw new ApiException('This account was not approved. Contact the CMS team.', 403);
        }
        if ($user['account_status'] === 'pending' && in_array($user['role'], ['staff', 'admin'], true)) {
            throw new ApiException('Your staff account is waiting for validation by an administrator.', 403);
        }

        /* If PHP's default algorithm got stronger since the hash was made, update it. */
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash((int) $user['user_id'], password_hash($password, PASSWORD_DEFAULT));
        }

        Auth::login($user);
        return self::publicUser($user);
    }

    /**
     * Creates an account. Clients are logged in immediately; couriers and
     * staff get a message that they must wait for validation.
     */
    public function register(array $input): array
    {
        $v = new Validator($input);
        $role     = $v->oneOf('role', 'Role', ['client', 'courier', 'staff']);
        $name     = $v->text('name', 'Full name', 120);
        $username = $v->text('username', 'Username', 30);
        $email    = $v->email('email', 'Email');
        $phone    = $v->text('phone', 'Phone', 20);
        $nif      = $v->text('nif', 'NIF', 9);
        $password = $v->text('password', 'Password', 72);
        $confirm  = $v->text('password_confirm', 'Confirm password', 72);
        if (empty($input['terms'])) {
            $v->addError('terms', 'You must accept the terms of service');
        }

        /* Format rules (the same ones js/validation.js checks in the browser) */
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
        if ($password !== null && $confirm !== null && $password !== $confirm) {
            $v->addError('password_confirm', 'Passwords do not match');
        }

        /* Unique values (also protected by UNIQUE keys in the database) */
        if ($username !== null && $this->users->isTaken('username', $username)) {
            $v->addError('username', 'This username is already taken');
        }
        if ($email !== null && $this->users->isTaken('email', $email)) {
            $v->addError('email', 'There is already an account with this email');
        }
        if ($nif !== null && $this->users->isTaken('nif', $nif)) {
            $v->addError('nif', 'There is already an account with this NIF');
        }
        $v->check();

        $status = $role === 'client' ? 'approved' : 'pending';
        $id = $this->users->create([
            'username'       => $username,
            'password_hash'  => password_hash($password, PASSWORD_DEFAULT),
            'email'          => $email,
            'name'           => $name,
            'phone'          => $phone,
            'nif'            => $nif,
            'role'           => $role,
            'account_status' => $status,
        ]);
        $user = $this->users->findById($id);

        if ($role === 'staff') {
            return ['user' => self::publicUser($user), 'logged_in' => false,
                    'message' => 'Account created. An administrator must validate it before you can log in.'];
        }
        Auth::login($user);
        return ['user' => self::publicUser($user), 'logged_in' => true,
                'message' => $role === 'courier'
                    ? 'Account created. Register your vehicles now; you can accept jobs after our staff validates your account.'
                    : 'Account created. Welcome!'];
    }

    /** The logged-in user, read again from the database (status may have changed). */
    public function me(): array
    {
        $session = Auth::requireLogin();
        $user = $this->users->findById($session['user_id']);
        if ($user === null || $user['account_status'] === 'rejected') {
            Auth::logout();
            throw new ApiException('Please log in first', 401);
        }
        return self::publicUser($user);
    }

    /** User data that can be sent to the browser (never the password hash). */
    public static function publicUser(array $u): array
    {
        return [
            'user_id'        => (int) $u['user_id'],
            'username'       => $u['username'],
            'name'           => $u['name'],
            'email'          => $u['email'],
            'phone'          => $u['phone'],
            'nif'            => $u['nif'],
            'role'           => $u['role'],
            'account_status' => $u['account_status'],
            'created_at'     => $u['created_at'],
        ];
    }
}
