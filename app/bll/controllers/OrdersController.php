<?php
/* =============================================================================
   OrdersController — the logged-in client's orders.
   GET  /api/orders              → all the client's orders (active first)
   GET  /api/orders/{id}         → detail: timeline, price breakdown, payments
   POST /api/orders/quote        {items:[{product_id, quantity}], origin_lat, origin_long,
                                  dest_lat, dest_long} → distance (OSRM) and price, nothing saved
   POST /api/orders              same body → creates the order ('awaiting_payment')
   POST /api/orders/{id}/cancel  → only before payment
   ============================================================================= */
class OrdersController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'list'],
            ['POST', 'quote', 'quote'],
            ['POST', '', 'create'],
            ['GET', '{id}', 'show'],
            ['POST', '{id}/cancel', 'cancel'],
        ];
    }

    public function list(array $params): void
    {
        $user = $this->requireRole('client');
        $this->ok((new OrderService())->listForClient($user['user_id']));
    }

    public function show(array $params): void
    {
        $user = $this->requireRole('client');
        $this->ok((new OrderService())->detailForClient($user['user_id'], $params['id']));
    }

    public function quote(array $params): void
    {
        $user = $this->requireRole('client');
        $this->ok((new OrderService())->quote($user['user_id'], $this->body()));
    }

    public function create(array $params): void
    {
        $user = $this->requireRole('client');
        $this->created((new OrderService())->create($user['user_id'], $this->body()));
    }

    public function cancel(array $params): void
    {
        $user = $this->requireRole('client');
        $this->ok((new OrderService())->cancel($user['user_id'], $params['id']));
    }
}
