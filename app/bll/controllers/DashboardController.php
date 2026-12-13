<?php
/* =============================================================================
   DashboardController — GET /api/dashboard → administrator KPIs.
   ============================================================================= */
class DashboardController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'show'],
        ];
    }

    public function show(array $params): void
    {
        $this->requireRole('admin');
        $this->ok((new DashboardService())->overview());
    }
}
