<?php
/* =============================================================================
   AccountController — the logged-in user's own details (any role).
   GET /api/account  → the user
   PUT /api/account  {name, username, email, phone, nif, password?}
   ============================================================================= */
class AccountController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'show'],
            ['PUT', '', 'update'],
        ];
    }

    public function show(array $params): void
    {
        $this->ok((new AccountService())->get($this->user()['user_id']));
    }

    public function update(array $params): void
    {
        $this->ok((new AccountService())->update($this->user()['user_id'], $this->body()));
    }
}
