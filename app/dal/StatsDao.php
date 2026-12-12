<?php
/* =============================================================================
   StatsDao — public numbers shown on the Home page to visitors who are not
   logged in (Sprint 2 brief: "number of routes made in that day, number of
   couriers, number of vehicles by type").
   ============================================================================= */
class StatsDao extends Dao
{
    /** Routes completed today (since 00:00 of the server's date). */
    public function routesCompletedToday(): int
    {
        return (int) $this->value(
            "SELECT COUNT(*) FROM routes
              WHERE status = 'completed' AND DATE(completed_at) = CURDATE()"
        );
    }

    /** Couriers whose account was validated by staff. */
    public function approvedCouriers(): int
    {
        return (int) $this->value(
            "SELECT COUNT(*) FROM users WHERE role = 'courier' AND account_status = 'approved'"
        );
    }

    /** Orders delivered since the beginning. */
    public function deliveredOrders(): int
    {
        return (int) $this->value("SELECT COUNT(*) FROM orders WHERE status = 'completed'");
    }

    /**
     * Approved vehicles per type. LEFT JOIN so that a type with no vehicles
     * still appears with 0.
     */
    public function vehiclesByType(): array
    {
        return $this->all(
            "SELECT t.type_name AS type, COUNT(v.vehicle_id) AS total
               FROM vehicle_types t
               LEFT JOIN vehicles v ON v.type_id = t.type_id AND v.approval_status = 'approved'
              GROUP BY t.type_id, t.type_name
              ORDER BY t.type_id"
        );
    }
}
