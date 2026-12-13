<?php
/* =============================================================================
   ProductDao — SQL for the products table (items registered by clients).
   ============================================================================= */
class ProductDao extends Dao
{
    /**
     * A client's products, newest first. in_orders = number of orders that
     * contain the product (a product used in an order cannot be deleted).
     */
    public function byClient(int $clientId): array
    {
        return $this->all(
            'SELECT p.product_id, p.description, p.category, p.weight_kg, p.volume_m3, p.created_at,
                    (SELECT COUNT(*) FROM order_products op WHERE op.product_id = p.product_id) AS in_orders
               FROM products p
              WHERE p.client_id = ?
              ORDER BY p.created_at DESC, p.product_id DESC',
            [$clientId]
        );
    }

    /** One product, only if it belongs to $clientId (null otherwise). */
    public function findForClient(int $productId, int $clientId): ?array
    {
        return $this->one(
            'SELECT * FROM products WHERE product_id = ? AND client_id = ?',
            [$productId, $clientId]
        );
    }

    public function create(int $clientId, string $description, string $category, float $weightKg, float $volumeM3): int
    {
        return $this->insert(
            'INSERT INTO products (client_id, description, category, weight_kg, volume_m3)
             VALUES (?, ?, ?, ?, ?)',
            [$clientId, $description, $category, $weightKg, $volumeM3]
        );
    }

    public function countInOrders(int $productId): int
    {
        return (int) $this->value('SELECT COUNT(*) FROM order_products WHERE product_id = ?', [$productId]);
    }

    public function delete(int $productId, int $clientId): int
    {
        return $this->run('DELETE FROM products WHERE product_id = ? AND client_id = ?', [$productId, $clientId]);
    }
}
