<?php
/* =============================================================================
   UsersController — user lists and account validation (staff / admin).
   GET  /api/users                   → every account (admin)
   GET  /api/users/pending/{role}    → couriers (staff, admin) or staff (admin) waiting
   GET  /api/users/couriers          → couriers with activity (staff, admin)
   GET  /api/users/staff             → staff team (admin)
   POST /api/users/{id}/approve | /reject
   ============================================================================= */
class UsersController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'all'],
            ['GET', 'pending/{role}', 'pending'],
            ['GET', 'couriers', 'couriers'],
            ['GET', 'staff', 'staff'],
            ['POST', '{id}/approve', 'approve'],
            ['POST', '{id}/reject', 'reject'],
        ];
    }

    public function all(array $params): void
    {
        $this->requireRole('admin');
        $this->ok((new UserValidationService())->allUsers());
    }

    public function pending(array $params): void
    {
        $user = $this->requireRole('staff', 'admin');
        $this->ok((new UserValidationService())->pending($user, $params['role']));
    }

    public function couriers(array $params): void
    {
        $this->requireRole('staff', 'admin');
        $this->ok((new UserValidationService())->couriers());
    }

    public function staff(array $params): void
    {
        $this->requireRole('admin');
        $this->ok((new UserValidationService())->staff());
    }

    public function approve(array $params): void
    {
        $user = $this->requireRole('staff', 'admin');
        $this->ok((new UserValidationService())->decide($user, $params['id'], true));
    }

    public function reject(array $params): void
    {
        $user = $this->requireRole('staff', 'admin');
        $this->ok((new UserValidationService())->decide($user, $params['id'], false));
    }
}
