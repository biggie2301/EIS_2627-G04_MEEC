<?php
/* =============================================================================
   OrderDao — SQL for orders, their products and their status history.
   changeStatus() is used by every part of the app that moves an order
   (payment, courier, dispatch, RTO), so the history is always written.
   ============================================================================= */
class OrderDao extends Dao
{
    /** Order + client + route (courier, vehicle) + e-POD, in one row. */
    private const SELECT = "SELECT o.*,
                c.name AS client_name, c.phone AS client_phone, c.email AS client_email,
                r.status AS route_status, r.courier_id, r.created_at AS route_created_at,
                cu.name AS courier_name, cu.phone AS courier_phone,
                v.license_plate, v.model AS vehicle_model, t.type_name AS vehicle_type,
                p.pod_type, p.recipient_name, p.code_verified, p.submitted_at AS pod_at,
                (SELECT MAX(h.changed_at) FROM order_status_history h
                  WHERE h.order_id = o.order_id AND h.new_status = 'in_progress') AS picked_up_at
           FROM orders o
           JOIN users c ON c.user_id = o.client_id
           LEFT JOIN routes r ON r.route_id = o.route_id
           LEFT JOIN users cu ON cu.user_id = r.courier_id
           LEFT JOIN vehicles v ON v.vehicle_id = r.vehicle_id
           LEFT JOIN vehicle_types t ON t.type_id = v.type_id
           LEFT JOIN proofs_of_delivery p ON p.order_id = o.order_id";

    public function find(int $orderId): ?array
    {
        return $this->one(self::SELECT . ' WHERE o.order_id = ?', [$orderId]);
    }

    /** A client's orders: active ones first, then newest first. */
    public function forClient(int $clientId): array
    {
        return $this->all(
            self::SELECT . " WHERE o.client_id = ?
              ORDER BY CASE WHEN o.status IN ('completed','returned','cancelled') THEN 1 ELSE 0 END,
                       o.created_at DESC, o.order_id DESC",
            [$clientId]
        );
    }

    /** Products of several orders (one query, grouped later in PHP). */
    public function productsOf(array $orderIds): array
    {
        if (!$orderIds) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($orderIds), '?'));
        return $this->all(
            "SELECT op.order_id, op.quantity, p.product_id, p.description, p.category, p.weight_kg, p.volume_m3
               FROM order_products op JOIN products p ON p.product_id = op.product_id
              WHERE op.order_id IN ($marks)
              ORDER BY op.order_id, p.description",
            array_values($orderIds)
        );
    }

    public function history(int $orderId): array
    {
        return $this->all(
            'SELECT h.old_status, h.new_status, h.note, h.changed_at, u.name AS changed_by_name, u.role AS changed_by_role
               FROM order_status_history h LEFT JOIN users u ON u.user_id = h.changed_by
              WHERE h.order_id = ? ORDER BY h.changed_at, h.history_id',
            [$orderId]
        );
    }

    public function create(array $o): int
    {
        return $this->insert(
            'INSERT INTO orders (client_id, pricing_id, origin_lat, origin_long, dest_lat, dest_long,
                                 distance_km, total_weight_kg, total_volume_m3, price_eur, status, attempt, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'awaiting_payment\', 1, NOW())',
            [$o['client_id'], $o['pricing_id'], $o['origin_lat'], $o['origin_long'], $o['dest_lat'], $o['dest_long'],
             $o['distance_km'], $o['total_weight_kg'], $o['total_volume_m3'], $o['price_eur']]
        );
    }

    public function addProduct(int $orderId, int $productId, int $quantity): void
    {
        $this->insert('INSERT INTO order_products (order_id, product_id, quantity) VALUES (?, ?, ?)',
            [$orderId, $productId, $quantity]);
    }

    public function addHistory(int $orderId, ?int $userId, ?string $old, string $new, ?string $note): void
    {
        $this->insert(
            'INSERT INTO order_status_history (order_id, changed_by, old_status, new_status, note, changed_at)
             VALUES (?, ?, ?, ?, ?, NOW())',
            [$orderId, $userId, $old, $new, $note]
        );
    }

    /**
     * Moves an order from one of $from statuses to $to, sets the extra columns
     * in $set, and writes the history. Returns false if the order was not in
     * one of the $from statuses (someone else changed it first).
     * Column names in $set come from our own code, never from the request.
     */
    public function changeStatus(int $orderId, array $from, string $to, ?int $userId, ?string $note, array $set = []): bool
    {
        $current = $this->value('SELECT status FROM orders WHERE order_id = ?', [$orderId]);
        if ($current === null || !in_array($current, $from, true)) {
            return false;
        }
        $sql = 'UPDATE orders SET status = ?';
        $params = [$to];
        foreach ($set as $column => $value) {
            if (!preg_match('/^[a-z_]+$/', $column)) {
                throw new InvalidArgumentException('Invalid column');
            }
            if ($value instanceof SqlExpr) {
                $sql .= ", $column = " . $value->sql;
            } else {
                $sql .= ", $column = ?";
                $params[] = $value;
            }
        }
        $sql .= ' WHERE order_id = ? AND status = ?';
        $params[] = $orderId;
        $params[] = $current;
        if ($this->run($sql, $params) !== 1) {
            return false;
        }
        $this->addHistory($orderId, $userId, $current, $to, $note);
        return true;
    }
}

