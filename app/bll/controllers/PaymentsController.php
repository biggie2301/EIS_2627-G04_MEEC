<?php
/* =============================================================================
   PaymentsController — MockGateway payments of the logged-in client.
   POST /api/payments              {order_id} → starts paying what the order owes
                                    (price, or the RTO fee) → {payment_id, payment_url, status}
   POST /api/payments/{id}/verify  → asks MockGateway and updates order + payment
   ============================================================================= */
class PaymentsController extends Controller
{
    public function routes(): array
    {
        return [
            ['POST', '', 'start'],
            ['POST', '{id}/verify', 'verify'],
        ];
    }

    public function start(array $params): void
    {
        $user = $this->requireRole('client');
        $orderId = (int) Request::input('order_id', 0);
        $this->ok((new PaymentService())->start($user['user_id'], $orderId));
    }

    public function verify(array $params): void
    {
        $user = $this->requireRole('client');
        $this->ok((new PaymentService())->verify($user['user_id'], $params['id']));
    }
}
