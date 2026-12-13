<?php
/* =============================================================================
   JobsController — the logged-in courier's jobs.
   GET  /api/jobs/available             → paid orders without courier (+ vehicles, active route)
   GET  /api/jobs/current               → active route, its orders and the map stops
   POST /api/jobs/accept                {order_ids:[…], vehicle_id} → route pooling (WP2)
   POST /api/jobs/orders/{id}/pickup    {actual_weight_kg} → in_progress, or rto_hold (WP4)
   POST /api/jobs/orders/{id}/deliver   multipart {recipient_name, delivery_code,
                                         signature (PNG data URL) | photo file} → completed
   POST /api/jobs/orders/{id}/cancel    {reason} → back to available orders
   POST /api/jobs/orders/{id}/return    → rto_hold → returned to sender (WP4)
   GET  /api/jobs/past                  → finished orders + KPIs
   GET  /api/jobs/orders/{id}/pod       → e-POD image (courier, client, staff, admin)
   ============================================================================= */
class JobsController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', 'available', 'available'],
            ['GET', 'current', 'current'],
            ['POST', 'accept', 'accept'],
            ['POST', 'orders/{id}/pickup', 'pickup'],
            ['POST', 'orders/{id}/deliver', 'deliver'],
            ['POST', 'orders/{id}/cancel', 'cancel'],
            ['POST', 'orders/{id}/return', 'returnToSender'],
            ['GET', 'past', 'past'],
            ['GET', 'orders/{id}/pod', 'pod'],
        ];
    }

    public function available(array $params): void
    {
        $this->ok((new JobService())->available($this->requireRole('courier')));
    }

    public function current(array $params): void
    {
        $this->ok((new JobService())->current($this->requireRole('courier')));
    }

    public function accept(array $params): void
    {
        $courier = $this->requireRole('courier');
        $ids = Request::input('order_ids', []);
        $vehicle = Request::input('vehicle_id');
        $this->ok((new JobService())->accept($courier, is_array($ids) ? $ids : [], $vehicle ? (int) $vehicle : null));
    }

    public function pickup(array $params): void
    {
        $this->ok((new JobService())->pickup($this->requireRole('courier'), $params['id'], $this->body()));
    }

    public function deliver(array $params): void
    {
        $this->ok((new JobService())->deliver($this->requireRole('courier'), $params['id'], $this->body()));
    }

    public function cancel(array $params): void
    {
        $this->ok((new JobService())->cancel($this->requireRole('courier'), $params['id'], $this->body()));
    }

    public function returnToSender(array $params): void
    {
        $this->ok((new JobService())->returnToSender($this->requireRole('courier'), $params['id']));
    }

    public function past(array $params): void
    {
        $this->ok((new JobService())->past($this->requireRole('courier')));
    }

    public function pod(array $params): void
    {
        $user = $this->requireRole('courier', 'client', 'staff', 'admin');
        [$path, $name] = (new JobService())->podFile($user, $params['id']);
        Response::file($path, $name);
    }
}
