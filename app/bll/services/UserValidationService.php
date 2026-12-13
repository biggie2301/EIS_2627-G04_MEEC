<?php
/* =============================================================================
   UserValidationService — account validation (UC-18, UC-21).
     • staff validate COURIERS (a courier can only accept jobs once approved);
     • administrators validate STAFF (a staff member can only log in once
       approved) and can also validate couriers;
     • only 'pending' accounts can be decided (409 otherwise).
   ============================================================================= */
class UserValidationService
{
    private UserAdminDao $dao;

    public function __construct()
    {
        $this->dao = new UserAdminDao();
    }

    /** Roles that $user may validate. */
    private function canValidate(array $user): array
    {
        return $user['role'] === 'admin' ? ['courier', 'staff'] : ($user['role'] === 'staff' ? ['courier'] : []);
    }

    public function pending(array $user, string $role): array
    {
        if (!in_array($role, $this->canValidate($user), true)) {
            throw new ApiException('You do not have permission to do this', 403);
        }
        return array_map(function ($u) {
            $u['user_id'] = (int) $u['user_id'];
            $u['vehicles'] = (int) $u['vehicles'];
            return $u;
        }, $this->dao->pending($role));
    }

    public function decide(array $user, int $userId, bool $approve): array
    {
        $target = $this->dao->find($userId);
        if ($target === null) {
            throw new ApiException('User not found', 404);
        }
        if (!in_array($target['role'], $this->canValidate($user), true)) {
            throw new ApiException('You do not have permission to validate this account', 403);
        }
        if (!$this->dao->decide($userId, $approve ? 'approved' : 'rejected', $user['user_id'])) {
            throw new ApiException('This account was already ' . $target['account_status'], 409);
        }
        return AuthService::publicUser($this->dao->find($userId));
    }

    public function couriers(): array
    {
        return array_map(function ($u) {
            foreach (['user_id', 'vehicles', 'deliveries'] as $k) {
                $u[$k] = (int) $u[$k];
            }
            $u['active_route'] = $u['active_route'] !== null ? (int) $u['active_route'] : null;
            return $u;
        }, $this->dao->couriers());
    }

    public function staff(): array
    {
        return array_map(function ($u) {
            foreach (['user_id', 'couriers_validated', 'vehicles_approved'] as $k) {
                $u[$k] = (int) $u[$k];
            }
            return $u;
        }, $this->dao->staff());
    }

    public function allUsers(): array
    {
        return array_map(function ($u) {
            $u['user_id'] = (int) $u['user_id'];
            return $u;
        }, $this->dao->all_users());
    }
}
