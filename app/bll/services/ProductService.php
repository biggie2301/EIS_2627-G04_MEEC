<?php
/* =============================================================================
   ProductService — rules for a client's products (UC-04).
     • a client only sees and changes their own products;
     • description, category, weight and volume are validated on the server;
     • a product that is already part of an order cannot be deleted (the
       order must keep its contents), so the API answers 409 Conflict.
   ============================================================================= */
class ProductService
{
    public const CATEGORIES = ['Electronics', 'Documents', 'Books', 'Clothing', 'Food & Beverage',
                               'Furniture', 'Home', 'Sports', 'Equipment', 'Other'];

    private ProductDao $products;

    public function __construct()
    {
        $this->products = new ProductDao();
    }

    public function listFor(int $clientId): array
    {
        return array_map([$this, 'format'], $this->products->byClient($clientId));
    }

    public function create(int $clientId, array $input): array
    {
        $v = new Validator($input);
        $description = $v->text('description', 'Description', 120);
        $category    = $v->oneOf('category', 'Category', self::CATEGORIES);
        $weight      = $v->number('weight_kg', 'Weight', 0.01, 10000);
        $volume      = $v->number('volume_m3', 'Volume', 0.0001, 50);
        $v->check();

        $id = $this->products->create($clientId, $description, $category, round($weight, 2), round($volume, 4));
        $product = $this->products->findForClient($id, $clientId);
        $product['in_orders'] = 0;
        return $this->format($product);
    }

    public function delete(int $clientId, int $productId): void
    {
        if ($this->products->findForClient($productId, $clientId) === null) {
            throw new ApiException('Product not found', 404);
        }
        if ($this->products->countInOrders($productId) > 0) {
            throw new ApiException('This product is part of an order and cannot be deleted', 409);
        }
        $this->products->delete($productId, $clientId);
    }

    /** Numbers as numbers (PDO returns DECIMAL columns as strings). */
    private function format(array $p): array
    {
        return [
            'product_id'  => (int) $p['product_id'],
            'description' => $p['description'],
            'category'    => $p['category'],
            'weight_kg'   => (float) $p['weight_kg'],
            'volume_m3'   => (float) $p['volume_m3'],
            'in_orders'   => (int) $p['in_orders'],
            'created_at'  => $p['created_at'],
        ];
    }
}
