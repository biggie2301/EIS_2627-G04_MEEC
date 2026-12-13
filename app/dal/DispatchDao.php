<?php
/* =============================================================================
   DispatchDao — SQL for the WP3 dispatch queue (dispatch_offers).
   Times are passed from PHP ($now) so every comparison uses the same clock.
   ============================================================================= */
class DispatchDao extends Dao
{
    /** Marks offers whose 60 s are over as 'expired'; returns their order ids. */
    public function expireOld(string $now): array
    {
        $ids = array_column($this->all(
            "SELECT DISTINCT order_id FROM dispatch_offers WHERE status = 'offered' AND expires_at <= ?", [$now]
        ), 'order_id');
        if ($ids) {
            $this->run("UPDATE dispatch_offers SET status = 'expired', responded_at = expires_at
                         WHERE status = 'offered' AND expires_at <= ?", [$now]);
        }
        return array_map('intval', $ids);
    }

    /** Paid orders without courier and without an offer running now. */
    public function waitingOrders(string $now): array
    {
        return array_map('intval', array_column($this->all(
            "SELECT o.order_id FROM orders o
              WHERE o.status = 'pending' AND o.route_id IS NULL
                AND NOT EXISTS (SELECT 1 FROM dispatch_offers d WHERE d.order_id = o.order_id
                                   AND d.status = 'offered' AND d.expires_at > ?)
              ORDER BY o.created_at", [$now]
        ), 'order_id'));
    }

    public function order(int $orderId): ?array
    {
        return $this->one('SELECT order_id, status, route_id, origin_lat, origin_long, dest_lat, dest_long,
                                  distance_km, total_weight_kg, total_volume_m3, price_eur
                             FROM orders WHERE order_id = ?', [$orderId]);
    }

    public function hasRunningOffer(int $orderId, string $now): bool
    {
        return (bool) $this->value(
            "SELECT COUNT(*) FROM dispatch_offers WHERE order_id = ? AND status = 'offered' AND expires_at > ?",
            [$orderId, $now]
        );
    }

    /** Couriers that already had an offer for this order (they are not asked again). */
    public function triedCouriers(int $orderId): array
    {
        return array_map('intval', array_column(
            $this->all('SELECT DISTINCT courier_id FROM dispatch_offers WHERE order_id = ?', [$orderId]), 'courier_id'));
    }

    /**
     * Validated couriers who are free: no active route and no offer running.
     */
    public function freeCouriers(string $now): array
    {
        return $this->all(
            "SELECT u.user_id, u.name FROM users u
              WHERE u.role = 'courier' AND u.account_status = 'approved'
                AND NOT EXISTS (SELECT 1 FROM routes r WHERE r.courier_id = u.user_id
                                   AND r.status IN ('initiated','in_progress'))
                AND NOT EXISTS (SELECT 1 FROM dispatch_offers d WHERE d.courier_id = u.user_id
                                   AND d.status = 'offered' AND d.expires_at > ?)",
            [$now]
        );
    }

    public function create(int $orderId, int $courierId, float $distanceKm, string $now, string $expires): int
    {
        return $this->insert(
            "INSERT INTO dispatch_offers (order_id, courier_id, distance_km, status, offered_at, expires_at)
             VALUES (?, ?, ?, 'offered', ?, ?)",
            [$orderId, $courierId, $distanceKm, $now, $expires]
        );
    }

    public function find(int $offerId): ?array
    {
        return $this->one('SELECT * FROM dispatch_offers WHERE offer_id = ?', [$offerId]);
    }

    public function respond(int $offerId, string $status, string $now): bool
    {
        return $this->run(
            "UPDATE dispatch_offers SET status = ?, responded_at = ? WHERE offer_id = ? AND status = 'offered'",
            [$status, $now, $offerId]
        ) === 1;
    }

    /** The courier's running offers with the order details. */
    public function runningFor(int $courierId, string $now): array
    {
        return $this->all(
            "SELECT d.offer_id, d.order_id, d.distance_km AS pickup_km, d.offered_at, d.expires_at,
                    o.origin_lat, o.origin_long, o.dest_lat, o.dest_long, o.distance_km,
                    o.total_weight_kg, o.total_volume_m3, o.price_eur
               FROM dispatch_offers d JOIN orders o ON o.order_id = d.order_id
              WHERE d.courier_id = ? AND d.status = 'offered' AND d.expires_at > ?
              ORDER BY d.offered_at",
            [$courierId, $now]
        );
    }

    /** Last offers, for the staff / admin overview. */
    public function recent(int $limit = 20): array
    {
        return $this->all(
            'SELECT d.*, u.name AS courier_name FROM dispatch_offers d JOIN users u ON u.user_id = d.courier_id
              ORDER BY d.offered_at DESC, d.offer_id DESC LIMIT ' . (int) $limit
        );
    }
}
