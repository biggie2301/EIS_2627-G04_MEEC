<?php
/* =============================================================================
   UserAdminDao — user lists for staff and administrators, and the account
   validation decisions.
   ============================================================================= */
class UserAdminDao extends Dao
{
    public function pending(string $role): array
    {
        return $this->all(
            "SELECT u.user_id, u.name, u.username, u.email, u.phone, u.nif, u.role, u.created_at,
                    (SELECT COUNT(*) FROM vehicles v WHERE v.courier_id = u.user_id) AS vehicles
               FROM users u WHERE u.role = ? AND u.account_status = 'pending' ORDER BY u.created_at",
            [$role]
        );
    }

    /** Couriers with who validated them and their activity. */
    public function couriers(): array
    {
        return $this->all(
            "SELECT u.user_id, u.name, u.email, u.phone, u.account_status, u.validated_at, s.name AS validated_by_name,
                    (SELECT COUNT(*) FROM vehicles v WHERE v.courier_id = u.user_id) AS vehicles,
                    (SELECT COUNT(*) FROM orders o JOIN routes r ON r.route_id = o.route_id
                      WHERE r.courier_id = u.user_id AND o.status = 'completed') AS deliveries,
                    (SELECT MAX(r.route_id) FROM routes r WHERE r.courier_id = u.user_id
                        AND r.status IN ('initiated','in_progress')) AS active_route
               FROM users u LEFT JOIN users s ON s.user_id = u.validated_by
              WHERE u.role = 'courier' ORDER BY u.account_status = 'pending' DESC, u.name"
        );
    }

    /** Staff members with what each one validated. */
    public function staff(): array
    {
        return $this->all(
            "SELECT u.user_id, u.name, u.email, u.account_status, u.validated_at,
                    (SELECT COUNT(*) FROM users x WHERE x.validated_by = u.user_id AND x.role = 'courier') AS couriers_validated,
                    (SELECT COUNT(*) FROM vehicles v WHERE v.approved_by = u.user_id AND v.approval_status = 'approved') AS vehicles_approved
               FROM users u WHERE u.role = 'staff' ORDER BY u.account_status = 'pending' DESC, u.name"
        );
    }

    public function all_users(): array
    {
        return $this->all(
            'SELECT u.user_id, u.name, u.username, u.email, u.phone, u.role, u.account_status, u.created_at
               FROM users u ORDER BY u.user_id'
        );
    }

    public function find(int $userId): ?array
    {
        return $this->one('SELECT * FROM users WHERE user_id = ?', [$userId]);
    }

    /** pending → approved / rejected, recording who decided. */
    public function decide(int $userId, string $status, int $byUserId): bool
    {
        return $this->run(
            "UPDATE users SET account_status = ?, validated_by = ?, validated_at = NOW()
              WHERE user_id = ? AND account_status = 'pending'",
            [$status, $byUserId, $userId]
        ) === 1;
    }
}
