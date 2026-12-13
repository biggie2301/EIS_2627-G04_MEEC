<?php
/* =============================================================================
   DeliveryCodeDao — reads and writes the WP5 delivery code of an order.
   ============================================================================= */
class DeliveryCodeDao extends Dao
{
    public function save(int $orderId, string $code): void
    {
        $this->run('UPDATE orders SET delivery_code = ?, code_generated_at = NOW() WHERE order_id = ?', [$code, $orderId]);
    }

    public function order(int $orderId): ?array
    {
        return $this->one('SELECT order_id, client_id, status, delivery_code FROM orders WHERE order_id = ?', [$orderId]);
    }
}
