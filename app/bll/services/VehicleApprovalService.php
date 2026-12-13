<?php
/* =============================================================================
   VehicleApprovalService — staff decisions on vehicles (UC-19, STF-04).
     • only 'pending' vehicles can be approved or rejected (409 otherwise);
     • approval requires both certificates uploaded and not expired;
     • the decision resolves the vehicle's open "documents updated" alerts;
     • a vehicle is eligible for routes when it is approved, its documents
       are valid AND its courier's account is validated.
   ============================================================================= */
class VehicleApprovalService
{
    private VehicleApprovalDao $dao;

    public function __construct()
    {
        $this->dao = new VehicleApprovalDao();
    }

    public function pending(): array
    {
        return array_map([$this, 'withChecks'], $this->dao->pending());
    }

    public function fleet(): array
    {
        return array_map([$this, 'withChecks'], $this->dao->fleet());
    }

    public function approve(int $vehicleId, int $staffId): array
    {
        $vehicle = $this->pendingVehicle($vehicleId);
        $problems = $this->documentProblems($vehicle);
        if ($problems) {
            throw new ApiException('Cannot approve: ' . implode('; ', $problems), 409);
        }
        Database::transaction(function () use ($vehicleId, $staffId) {
            $this->dao->decide($vehicleId, 'approved', $staffId);
            $this->dao->resolveDocAlerts($vehicleId, $staffId);
        });
        return $this->withChecks($this->dao->find($vehicleId));
    }

    public function reject(int $vehicleId, int $staffId): array
    {
        $this->pendingVehicle($vehicleId);
        Database::transaction(function () use ($vehicleId, $staffId) {
            $this->dao->decide($vehicleId, 'rejected', $staffId);
            $this->dao->resolveDocAlerts($vehicleId, $staffId);
        });
        return $this->withChecks($this->dao->find($vehicleId));
    }

    private function pendingVehicle(int $vehicleId): array
    {
        $vehicle = $this->dao->find($vehicleId);
        if ($vehicle === null) {
            throw new ApiException('Vehicle not found', 404);
        }
        if ($vehicle['approval_status'] !== 'pending') {
            throw new ApiException('This vehicle was already ' . $vehicle['approval_status'], 409);
        }
        return $vehicle;
    }

    /** Problems with the two certificates (empty array = both fine). */
    private function documentProblems(array $v): array
    {
        $today = date('Y-m-d');
        $problems = [];
        foreach (['insurance', 'inspection'] as $kind) {
            if (empty($v[$kind . '_doc'])) {
                $problems[] = "$kind certificate missing";
            } elseif ($v[$kind . '_expiry_date'] < $today) {
                $problems[] = "$kind certificate expired";
            }
        }
        return $problems;
    }

    /** Vehicle data + the checklist shown on the approval card. */
    private function withChecks(array $v): array
    {
        $today = date('Y-m-d');
        $data = VehicleService::format($v);
        $data['courier_name'] = $v['courier_name'];
        $data['courier_email'] = $v['courier_email'];
        $data['courier_status'] = $v['courier_status'];
        $data['approved_by_name'] = $v['approved_by_name'];
        $data['checks'] = [
            ['label' => 'Courier account validated', 'ok' => $v['courier_status'] === 'approved'],
            ['label' => 'Insurance certificate uploaded and valid', 'ok' => !empty($v['insurance_doc']) && $v['insurance_expiry_date'] >= $today],
            ['label' => 'Inspection certificate uploaded and valid', 'ok' => !empty($v['inspection_doc']) && $v['inspection_expiry_date'] >= $today],
        ];
        $data['can_approve'] = !$this->documentProblems($v);
        /* eligible for routes: vehicle rules + courier validated */
        if ($v['courier_status'] !== 'approved') {
            $data['eligible'] = false;
            $data['not_eligible_because'][] = 'courier not validated';
        }
        return $data;
    }
}
