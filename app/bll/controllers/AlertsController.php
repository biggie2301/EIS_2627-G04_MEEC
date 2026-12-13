<?php
/* =============================================================================
   AlertsController — vehicle alerts for staff.
   GET  /api/alerts                → counters + open alerts (checks expiry dates first)
   POST /api/alerts/{id}/resolve
   ============================================================================= */
class AlertsController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'list'],
            ['POST', '{id}/resolve', 'resolve'],
        ];
    }

    public function list(array $params): void
    {
        $this->requireRole('staff', 'admin');
        $this->ok((new AlertService())->overview());
    }

    public function resolve(array $params): void
    {
        $user = $this->requireRole('staff', 'admin');
        (new AlertService())->resolve($params['id'], $user['user_id']);
        $this->ok(['resolved' => $params['id']]);
    }
}
