<?php
/* =============================================================================
   Auth — who is logged in (PHP session).
   -----------------------------------------------------------------------------
   After a successful login the business logic calls Auth::login($user). PHP
   keeps the user's id and role in $_SESSION on the server; the browser only
   gets a random session cookie (CMSSESSID). Every request then knows who is
   calling without sending the password again.
   Controllers protect their endpoints with:
       Auth::requireLogin()                 → 401 if nobody is logged in
       Auth::requireRole('staff', 'admin')  → 403 if the role is not allowed
   Checking the password itself (password_verify) is done by AuthService.
   ============================================================================= */
class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            return;
        }
        session_name('CMSSESSID');
        session_set_cookie_params([
            'lifetime' => 0,          // until the browser is closed
            'path'     => '/',
            'httponly' => true,       // JavaScript cannot read the cookie
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** Stores the user in the session. $user is a row of the users table. */
    public static function login(array $user): void
    {
        session_regenerate_id(true);  // new session id after login (prevents session fixation)
        $_SESSION['user'] = [
            'user_id' => (int) $user['user_id'],
            'role'    => $user['role'],
            'name'    => $user['name'],
            'email'   => $user['email'],
        ];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /** ['user_id', 'role', 'name', 'email'] of the logged-in user, or null. */
    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function id(): ?int
    {
        return isset($_SESSION['user']) ? (int) $_SESSION['user']['user_id'] : null;
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user === null) {
            throw new ApiException('Please log in first', 401);
        }
        return $user;
    }

    public static function requireRole(string ...$roles): array
    {
        $user = self::requireLogin();
        if (!in_array($user['role'], $roles, true)) {
            throw new ApiException('You do not have permission to do this', 403);
        }
        return $user;
    }
}
