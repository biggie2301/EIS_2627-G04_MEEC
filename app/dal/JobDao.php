<?php
/* =============================================================================
   JobDao — SQL for the courier's work: available orders, routes, e-POD.
   ============================================================================= */
class JobDao extends Dao
{
    private const ORDER_COLUMNS = 'o.order_id, o.client_id, o.route_id, o.pricing_id, o.status, o.attempt,
             o.origin_lat, o.origin_long, o.dest_lat, o.dest_long, o.distance_km,
             o.total_weight_kg, o.total_volume_m3, o.actual_weight_kg, o.price_eur, o.rto_fee_eur,
             o.created_at, o.completed_at, c.name AS client_name, c.phone AS client_phone';

    /** Where the courier is: destination of the last completed delivery (view), or null. */
    public function lastDropoff(int $courierId): ?array
    {
        return $this->one('SELECT lat, lng FROM v_courier_last_dropoff WHERE courier_id = ? LIMIT 1', [$courierId]);
    }

    /**
     * Paid orders without a courier. Orders currently offered to ANOTHER
     * courier (WP3, offer not expired) are hidden until the offer ends.
     */
    public function available(int $courierId, string $now): array
    {
        return $this->all(
            'SELECT ' . self::ORDER_COLUMNS . ',
                    (SELECT COUNT(*) FROM order_products op WHERE op.order_id = o.order_id) AS line_count,
                    (SELECT SUM(op.quantity) FROM order_products op WHERE op.order_id = o.order_id) AS items
               FROM orders o JOIN users c ON c.user_id = o.client_id
              WHERE o.status = \'pending\' AND o.route_id IS NULL
                AND NOT EXISTS (SELECT 1 FROM dispatch_offers d
                                 WHERE d.order_id = o.order_id AND d.status = \'offered\'
                                   AND d.expires_at > ? AND d.courier_id <> ?)
              ORDER BY o.created_at',
            [$now, $courierId]
        );
    }

    public function order(int $orderId): ?array
    {
        return $this->one('SELECT ' . self::ORDER_COLUMNS . ', o.delivery_code
                             FROM orders o JOIN users c ON c.user_id = o.client_id WHERE o.order_id = ?', [$orderId]);
    }

    /** The courier's route that is 'initiated' or 'in_progress' (at most one). */
    public function activeRoute(int $courierId): ?array
    {
        return $this->one(
            "SELECT r.*, v.license_plate, v.model, t.type_name, t.max_weight_kg, t.max_volume_m3
               FROM routes r JOIN vehicles v ON v.vehicle_id = r.vehicle_id
               JOIN vehicle_types t ON t.type_id = v.type_id
              WHERE r.courier_id = ? AND r.status IN ('initiated','in_progress')
              ORDER BY r.route_id DESC LIMIT 1",
            [$courierId]
        );
    }

    /** Orders of a route (without the delivery code: the courier must ask the recipient). */
    public function routeOrders(int $routeId): array
    {
        return $this->all(
            'SELECT ' . self::ORDER_COLUMNS . ',
                    (SELECT SUM(op.quantity) FROM order_products op WHERE op.order_id = o.order_id) AS items
               FROM orders o JOIN users c ON c.user_id = o.client_id
              WHERE o.route_id = ? ORDER BY o.order_id',
            [$routeId]
        );
    }

    /** Weight and volume still on the route (measured weight when known). */
    public function routeLoad(int $routeId): array
    {
        $row = $this->one(
            "SELECT COALESCE(SUM(COALESCE(actual_weight_kg, total_weight_kg)), 0) AS weight,
                    COALESCE(SUM(total_volume_m3), 0) AS volume
               FROM orders WHERE route_id = ? AND status IN ('initiated','in_progress','rto_hold')",
            [$routeId]
        );
        return ['weight' => (float) $row['weight'], 'volume' => (float) $row['volume']];
    }

    public function createRoute(int $courierId, int $vehicleId): int
    {
        return $this->insert(
            "INSERT INTO routes (courier_id, vehicle_id, status, created_at) VALUES (?, ?, 'initiated', NOW())",
            [$courierId, $vehicleId]
        );
    }

    public function startRoute(int $routeId): void
    {
        $this->run("UPDATE routes SET status = 'in_progress', started_at = COALESCE(started_at, NOW())
                     WHERE route_id = ? AND status = 'initiated'", [$routeId]);
    }

    public function updateRouteDistance(int $routeId): void
    {
        $this->run('UPDATE routes SET distance_km = (SELECT COALESCE(SUM(distance_km), 0) FROM orders WHERE route_id = ?)
                     WHERE route_id = ?', [$routeId, $routeId]);
    }

    /** Counts the route's orders by group: still open / finished well. */
    public function routeCounts(int $routeId): array
    {
        $row = $this->one(
            "SELECT SUM(CASE WHEN status IN ('initiated','in_progress','rto_hold') THEN 1 ELSE 0 END) AS open_orders,
                    SUM(CASE WHEN status IN ('completed','returned') THEN 1 ELSE 0 END) AS done_orders
               FROM orders WHERE route_id = ?",
            [$routeId]
        );
        return ['open' => (int) $row['open_orders'], 'done' => (int) $row['done_orders']];
    }

    public function closeRoute(int $routeId, string $status): void
    {
        $this->run("UPDATE routes SET status = ?, completed_at = NOW() WHERE route_id = ? AND status IN ('initiated','in_progress')",
            [$status, $routeId]);
    }

    /** WP3: the accepted order's offers are closed (accepted for this courier, expired for others). */
    public function closeOffers(int $orderId, int $courierId, string $now): void
    {
        $this->run("UPDATE dispatch_offers SET status = CASE WHEN courier_id = ? THEN 'accepted' ELSE 'expired' END,
                           responded_at = ?
                     WHERE order_id = ? AND status = 'offered'",
            [$courierId, $now, $orderId]);
    }

    public function insertPod(int $orderId, string $type, string $path, string $recipient, bool $codeOk, int $courierId): void
    {
        $this->insert(
            'INSERT INTO proofs_of_delivery (order_id, pod_type, file_path, recipient_name, code_verified, submitted_by, submitted_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [$orderId, $type, $path, $recipient, $codeOk ? 1 : 0, $courierId]
        );
    }

    public function pod(int $orderId): ?array
    {
        return $this->one(
            'SELECT p.*, o.client_id, r.courier_id FROM proofs_of_delivery p
               JOIN orders o ON o.order_id = p.order_id LEFT JOIN routes r ON r.route_id = o.route_id
              WHERE p.order_id = ?',
            [$orderId]
        );
    }

    /** Orders the courier finished (delivered or returned), newest first. */
    public function past(int $courierId): array
    {
        return $this->all(
            "SELECT " . self::ORDER_COLUMNS . ", r.route_id AS route_no, v.license_plate, t.type_name,
                    p.pod_type, p.recipient_name, p.code_verified
               FROM orders o
               JOIN routes r ON r.route_id = o.route_id
               JOIN users c ON c.user_id = o.client_id
               JOIN vehicles v ON v.vehicle_id = r.vehicle_id
               JOIN vehicle_types t ON t.type_id = v.type_id
               LEFT JOIN proofs_of_delivery p ON p.order_id = o.order_id
              WHERE r.courier_id = ? AND o.status IN ('completed','returned')
              ORDER BY o.completed_at DESC",
            [$courierId]
        );
    }
}
