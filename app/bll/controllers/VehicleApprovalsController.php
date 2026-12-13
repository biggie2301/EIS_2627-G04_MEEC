<?php
/* =============================================================================
   VehicleApprovalsController — staff review of vehicles.
   GET  /api/vehicle-approvals              → vehicles waiting for a decision (+ checklist)
   GET  /api/vehicle-approvals/fleet        → every vehicle with its compliance status
   POST /api/vehicle-approvals/{id}/approve
   POST /api/vehicle-approvals/{id}/reject
   Documents are opened with GET /api/vehicles/{id}/documents/{kind}.
   ============================================================================= */
class VehicleApprovalsController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'pending'],
            ['GET', 'fleet', 'fleet'],
            ['POST', '{id}/approve', 'approve'],
            ['POST', '{id}/reject', 'reject'],
        ];
    }

    public function pending(array $params): void
    {
        $this->requireRole('staff', 'admin');
        $this->ok((new VehicleApprovalService())->pending());
    }

    public function fleet(array $params): void
    {
        $this->requireRole('staff', 'admin');
        $this->ok((new VehicleApprovalService())->fleet());
    }

    public function approve(array $params): void
    {
        $user = $this->requireRole('staff', 'admin');
        $this->ok((new VehicleApprovalService())->approve($params['id'], $user['user_id']));
    }

    public function reject(array $params): void
    {
        $user = $this->requireRole('staff', 'admin');
        $this->ok((new VehicleApprovalService())->reject($params['id'], $user['user_id']));
    }
}
