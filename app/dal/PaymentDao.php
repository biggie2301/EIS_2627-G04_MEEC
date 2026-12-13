<?php
/* =============================================================================
   PaymentDao — SQL for the payments table (MockGateway payments, WP1 / WP4).
   ============================================================================= */
class PaymentDao extends Dao
{
    public function find(int $paymentId): ?array
    {
        return $this->one('SELECT * FROM payments WHERE payment_id = ?', [$paymentId]);
    }

    public function forOrder(int $orderId): array
    {
        return $this->all('SELECT * FROM payments WHERE order_id = ? ORDER BY created_at, payment_id', [$orderId]);
    }

    /** The open (pending) payment of a type for an order, if there is one. */
    public function pendingFor(int $orderId, string $type): ?array
    {
        return $this->one(
            "SELECT * FROM payments WHERE order_id = ? AND payment_type = ? AND status = 'pending'
              ORDER BY payment_id DESC LIMIT 1",
            [$orderId, $type]
        );
    }

    public function create(int $orderId, string $type, float $amount, string $currency): int
    {
        return $this->insert(
            'INSERT INTO payments (order_id, payment_type, amount_eur, currency, status, created_at)
             VALUES (?, ?, ?, ?, \'pending\', NOW())',
            [$orderId, $type, $amount, $currency]
        );
    }

    public function setGateway(int $paymentId, string $gatewayId, ?string $url): void
    {
        $this->run('UPDATE payments SET gateway_payment_id = ?, payment_url = ? WHERE payment_id = ?',
            [$gatewayId, $url, $paymentId]);
    }

    /** pending → paid / failed. Returns false if it was not pending anymore. */
    public function setStatus(int $paymentId, string $status): bool
    {
        return $this->run(
            "UPDATE payments SET status = ?, paid_at = CASE WHEN ? = 'paid' THEN NOW() ELSE NULL END
              WHERE payment_id = ? AND status = 'pending'",
            [$status, $status, $paymentId]
        ) === 1;
    }
}
