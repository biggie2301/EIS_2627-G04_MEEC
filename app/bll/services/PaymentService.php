<?php
/* =============================================================================
   PaymentService — virtual payments through the MockGateway API (WP1, WP4).
   -----------------------------------------------------------------------------
   Flow (WP1):
     1. the client clicks "Pay" → start(): we create a 'pending' row in
        payments and call  POST {mockgateway}/api/pg/{slug}/init
        {amount, currency} with the header  Authorization: Bearer sk_test_…
        MockGateway answers {payment_url, payment_id};
     2. the browser opens payment_url (MockGateway's payment page);
     3. back on our page the client clicks "I have paid" → verify(): we call
        GET {mockgateway}/api/pg/{slug}/verify/{payment_id} and read "status";
     4. when it is paid, onPaid() moves the order awaiting_payment → pending
        (now couriers can see it) and starts the dispatch (WP3).
   The same flow pays the Return-to-Origin fee of an order on 'rto_hold'
   (WP4); when paid, the parcel is released and the delivery continues.
   The secret key stays on the server (config.php), never in the browser.
   Without a key in config.php (and simulate_without_key = true) payments
   are simulated and confirmed at once, so the app still works in a demo.
   ============================================================================= */
class PaymentService
{
    private const PAID = ['paid', 'success', 'succeeded', 'successful', 'completed', 'complete', 'captured', 'approved'];
    private const FAILED = ['failed', 'failure', 'declined', 'canceled', 'cancelled', 'expired', 'error', 'refused', 'rejected'];

    private PaymentDao $payments;
    private OrderDao $orders;

    public function __construct()
    {
        $this->payments = new PaymentDao();
        $this->orders = new OrderDao();
    }

    /** Starts the payment of what the order owes now (order price or RTO fee). */
    public function start(int $clientId, int $orderId): array
    {
        $o = $this->ownOrder($clientId, $orderId);
        if ($o['status'] === 'awaiting_payment') {
            $type = 'order';
            $amount = (float) $o['price_eur'];
        } elseif ($o['status'] === 'rto_hold' && $o['rto_fee_eur'] !== null) {
            $type = 'rto_fee';
            $amount = (float) $o['rto_fee_eur'];
        } else {
            throw new ApiException('This order has nothing to pay', 409);
        }

        /* A payment already started and not finished: reuse its page */
        $open = $this->payments->pendingFor($orderId, $type);
        if ($open !== null && $open['payment_url']) {
            return $this->result($open, 'pending');
        }
        $paymentId = $open ? (int) $open['payment_id'] : $this->payments->create($orderId, $type, $amount, config('mockgateway.currency', 'EUR'));

        if (!config('mockgateway.api_key')) {
            if (!config('mockgateway.simulate_without_key', true)) {
                throw new ApiException('MockGateway is not configured: add the slug and key to app/config/config.php', 503);
            }
            $this->onPaid($this->payments->find($paymentId), $clientId, 'simulated — no MockGateway key configured');
            return $this->result($this->payments->find($paymentId), 'paid') + ['simulated' => true];
        }

        $init = $this->gatewayInit($amount);
        $gatewayId = (string) ($init['payment_id'] ?? $init['id'] ?? '');
        $url = $init['payment_url'] ?? $init['url'] ?? null;
        if ($gatewayId === '' || !$url) {
            throw new ApiException('MockGateway did not return a payment_url / payment_id', 502);
        }
        $this->payments->setGateway($paymentId, $gatewayId, $url);
        return $this->result($this->payments->find($paymentId), 'pending');
    }

    /** Asks MockGateway whether the payment is done and applies the result. */
    public function verify(int $clientId, int $paymentId): array
    {
        $payment = $this->payments->find($paymentId);
        if ($payment === null) {
            throw new ApiException('Payment not found', 404);
        }
        $this->ownOrder($clientId, (int) $payment['order_id']);
        if ($payment['status'] !== 'pending' || !$payment['gateway_payment_id']) {
            return $this->result($payment, $payment['status']);
        }

        $answer = HttpClient::getJson($this->gatewayUrl('verify/' . rawurlencode($payment['gateway_payment_id'])), $this->authHeader());
        $status = strtolower((string) ($answer['status'] ?? ''));
        if (in_array($status, self::PAID, true)) {
            $this->onPaid($payment, $clientId, 'MockGateway ' . $payment['gateway_payment_id']);
            return $this->result($this->payments->find($paymentId), 'paid');
        }
        if (in_array($status, self::FAILED, true)) {
            $this->payments->setStatus($paymentId, 'failed');
            return $this->result($this->payments->find($paymentId), 'failed');
        }
        return $this->result($payment, 'pending') + ['gateway_status' => $status ?: 'unknown'];
    }

    /** Payment confirmed: update the payment and move the order on. */
    private function onPaid(array $payment, int $userId, string $reference): void
    {
        $orderId = (int) $payment['order_id'];
        $released = Database::transaction(function () use ($payment, $orderId, $userId, $reference) {
            if (!$this->payments->setStatus((int) $payment['payment_id'], 'paid')) {
                return false;                       // already processed
            }
            if ($payment['payment_type'] === 'order') {
                $this->orders->changeStatus($orderId, ['awaiting_payment'], 'pending', $userId,
                    'Payment confirmed (' . $reference . ') — waiting for a courier');
                return 'order';
            }
            $this->orders->changeStatus($orderId, ['rto_hold'], 'in_progress', $userId,
                'Extra fee paid (' . $reference . ') — parcel released from Return-to-Origin hold');
            return 'rto';
        });
        /* WP3: a newly paid order is offered to the nearest courier */
        if ($released === 'order' && class_exists('DispatchService')) {
            (new DispatchService())->offerOrder($orderId);
        }
    }

    private function gatewayInit(float $amount): array
    {
        $body = ['amount' => round($amount, 2), 'currency' => config('mockgateway.currency', 'EUR')];
        try {
            return HttpClient::postJson($this->gatewayUrl('init'), $body, $this->authHeader());
        } catch (ApiException $e) {
            /* Some MockGateway templates only accept whole numbers (cents) */
            if (strpos($e->getMessage(), 'error 422') === false) {
                throw $e;
            }
            $body['amount'] = (int) round($amount * 100);
            return HttpClient::postJson($this->gatewayUrl('init'), $body, $this->authHeader());
        }
    }

    private function gatewayUrl(string $action): string
    {
        $slug = config('mockgateway.slug');
        if (!$slug) {
            throw new ApiException('MockGateway slug missing in app/config/config.php', 503);
        }
        return rtrim(config('mockgateway.base_url'), '/') . '/api/pg/' . rawurlencode($slug) . '/' . $action;
    }

    private function authHeader(): array
    {
        return ['Authorization: Bearer ' . config('mockgateway.api_key')];
    }

    private function ownOrder(int $clientId, int $orderId): array
    {
        $o = $this->orders->find($orderId);
        if ($o === null || (int) $o['client_id'] !== $clientId) {
            throw new ApiException('Order not found', 404);
        }
        return $o;
    }

    private function result(array $p, string $status): array
    {
        return [
            'payment_id'  => (int) $p['payment_id'],
            'order_id'    => (int) $p['order_id'],
            'type'        => $p['payment_type'],
            'amount'      => (float) $p['amount_eur'],
            'status'      => $status,
            'payment_url' => $status === 'pending' ? $p['payment_url'] : null,
        ];
    }
}
