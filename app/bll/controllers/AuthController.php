<?php
/* =============================================================================
   AuthController — login, registration, logout and "who am I".
   POST /api/auth/login     {email, password}           → the user (session opened)
   POST /api/auth/register  {role, name, username, email, phone, nif,
                             password, password_confirm, terms}
   POST /api/auth/logout                                → session closed
   GET  /api/auth/me                                    → the logged-in user (401 if none)
   ============================================================================= */
class AuthController extends Controller
{
    public function routes(): array
    {
        return [
            ['POST', 'login', 'login'],
            ['POST', 'register', 'register'],
            ['POST', 'logout', 'logout'],
            ['GET', 'me', 'me'],
        ];
    }

    public function login(array $params): void
    {
        $this->ok((new AuthService())->login($this->body()));
    }

    public function register(array $params): void
    {
        $this->created((new AuthService())->register($this->body()));
    }

    public function logout(array $params): void
    {
        Auth::logout();
        $this->ok(['logged_out' => true]);
    }

    public function me(array $params): void
    {
        $this->ok((new AuthService())->me());
    }
}
