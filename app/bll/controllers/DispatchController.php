<?php
/* =============================================================================
   DispatchController — WP3 dispatch queue.
   GET  /api/dispatch/offers               → offers waiting for the courier (polled every 5 s)
   POST /api/dispatch/offers/{id}/accept   → the order joins the courier's route
   POST /api/dispatch/offers/{id}/decline  → offered to the next nearest courier
   GET  /api/dispatch/recent               → last offers (staff / admin)
   ============================================================================= */
class DispatchController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', 'offers', 'offers'],
            ['POST', 'offers/{id}/accept', 'accept'],
            ['POST', 'offers/{id}/decline', 'decline'],
            ['GET', 'recent', 'recent'],
        ];
    }

    public function offers(array $params): void
    {
        $courier = $this->requireRole('courier');
        $this->ok((new DispatchService())->offersFor($courier['user_id']));
    }

    public function accept(array $params): void
    {
        $this->ok((new DispatchService())->respond($this->requireRole('courier'), $params['id'], true));
    }

    public function decline(array $params): void
    {
        $this->ok((new DispatchService())->respond($this->requireRole('courier'), $params['id'], false));
    }

    public function recent(array $params): void
    {
        $this->requireRole('staff', 'admin');
        $this->ok((new DispatchService())->recent());
    }
}
