<?php
/* =============================================================================
   DashboardDao — aggregate queries for the administrator dashboard (UC-22).
   Only portable SQL (COUNT, SUM, GROUP BY, SUBSTR) is used; durations are
   calculated in PHP.
   ============================================================================= */
class DashboardDao extends Dao
{
    public function usersByRoleAndStatus(): array
    {
        return $this->all('SELECT role, account_status, COUNT(*) AS total FROM users GROUP BY role, account_status');
    }

    public function ordersByStatus(): array
    {
        return $this->all('SELECT status, COUNT(*) AS total FROM orders GROUP BY status');
    }

    public function vehicles(): array
    {
        return $this->all(
            'SELECT v.approval_status, v.insurance_expiry_date, v.inspection_expiry_date, v.insurance_doc, v.inspection_doc,
                    t.type_name, c.account_status AS courier_status
               FROM vehicles v JOIN vehicle_types t ON t.type_id = v.type_id JOIN users c ON c.user_id = v.courier_id'
        );
    }

    public function vehicleTypes(): array
    {
        return $this->all('SELECT type_name FROM vehicle_types ORDER BY type_id');
    }

    public function routeCounts(): array
    {
        return $this->one(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status IN ('initiated','in_progress') THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
                    COUNT(DISTINCT CASE WHEN status IN ('initiated','in_progress') THEN courier_id END) AS active_couriers
               FROM routes"
        );
    }

    /** Paid money per month (YYYY-MM) from $fromMonth on. */
    public function revenueByMonth(string $fromMonth): array
    {
        return $this->all(
            "SELECT SUBSTR(paid_at, 1, 7) AS month, SUM(amount_eur) AS revenue, COUNT(*) AS payments
               FROM payments WHERE status = 'paid' AND SUBSTR(paid_at, 1, 7) >= ?
              GROUP BY SUBSTR(paid_at, 1, 7) ORDER BY month",
            [$fromMonth]
        );
    }

    public function revenueTotal(): float
    {
        return (float) $this->value("SELECT COALESCE(SUM(amount_eur), 0) FROM payments WHERE status = 'paid'");
    }

    /** Deliveries per day (YYYY-MM-DD) from $fromDay on. */
    public function deliveriesByDay(string $fromDay): array
    {
        return $this->all(
            "SELECT SUBSTR(completed_at, 1, 10) AS day, COUNT(*) AS total FROM orders
              WHERE status = 'completed' AND SUBSTR(completed_at, 1, 10) >= ?
              GROUP BY SUBSTR(completed_at, 1, 10)",
            [$fromDay]
        );
    }

    /** Delivered orders with the moment they were paid and picked up (delivery speed). */
    public function deliveredTimes(): array
    {
        return $this->all(
            "SELECT o.order_id, o.created_at, o.completed_at, o.distance_km,
                    (SELECT MIN(h.changed_at) FROM order_status_history h WHERE h.order_id = o.order_id AND h.new_status = 'pending') AS paid_at,
                    (SELECT MIN(h.changed_at) FROM order_status_history h WHERE h.order_id = o.order_id AND h.new_status = 'in_progress') AS picked_at
               FROM orders o WHERE o.status = 'completed' AND o.completed_at IS NOT NULL"
        );
    }

    /** Orders picked up, and how many of them went to Return-to-Origin hold (WP4). */
    public function rtoCounts(): array
    {
        return $this->one(
            "SELECT
               (SELECT COUNT(DISTINCT order_id) FROM order_status_history WHERE new_status IN ('in_progress','rto_hold')) AS picked_up,
               (SELECT COUNT(DISTINCT order_id) FROM order_status_history WHERE new_status = 'rto_hold') AS rto,
               (SELECT COUNT(*) FROM orders WHERE status = 'returned') AS returned"
        );
    }

    public function topCouriers(): array
    {
        return $this->all(
            "SELECT u.name, COUNT(o.order_id) AS deliveries, COALESCE(SUM(o.distance_km), 0) AS distance_km,
                    COALESCE(SUM(o.price_eur), 0) AS value_eur
               FROM users u
               JOIN routes r ON r.courier_id = u.user_id
               JOIN orders o ON o.route_id = r.route_id AND o.status = 'completed'
              WHERE u.role = 'courier'
              GROUP BY u.user_id, u.name ORDER BY deliveries DESC, value_eur DESC LIMIT 5"
        );
    }
}
