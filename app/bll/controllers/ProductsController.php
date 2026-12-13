<?php
/* =============================================================================
   ProductsController — the logged-in client's products.
   GET    /api/products        → list (with in_orders)
   POST   /api/products        {description, category, weight_kg, volume_m3}
   DELETE /api/products/{id}   → only if the product is in no order
   ============================================================================= */
class ProductsController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'list'],
            ['POST', '', 'create'],
            ['DELETE', '{id}', 'delete'],
        ];
    }

    public function list(array $params): void
    {
        $user = $this->requireRole('client');
        $this->ok((new ProductService())->listFor($user['user_id']));
    }

    public function create(array $params): void
    {
        $user = $this->requireRole('client');
        $this->created((new ProductService())->create($user['user_id'], $this->body()));
    }

    public function delete(array $params): void
    {
        $user = $this->requireRole('client');
        (new ProductService())->delete($user['user_id'], $params['id']);
        $this->ok(['deleted' => $params['id']]);
    }
}
