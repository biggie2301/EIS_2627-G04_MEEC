<?php
/* =============================================================================
   VehicleApprovalDao — SQL used by staff to review vehicles (UC-19, STF-04).
   ============================================================================= */
class VehicleApprovalDao extends Dao
{
    private const SELECT = 'SELECT v.*, t.type_name, t.max_weight_kg, t.max_volume_m3,
                                   c.name AS courier_name, c.email AS courier_email,
                                   c.account_status AS courier_status,
                                   s.name AS approved_by_name
                              FROM vehicles v
                              JOIN vehicle_types t ON t.type_id = v.type_id
                              JOIN users c ON c.user_id = v.courier_id
                              LEFT JOIN users s ON s.user_id = v.approved_by';

    /** Vehicles waiting for a decision, oldest change first. */
    public function pending(): array
    {
        return $this->all(self::SELECT . " WHERE v.approval_status = 'pending' ORDER BY v.docs_updated_at, v.vehicle_id");
    }

    /** Every vehicle (the Fleet table). */
    public function fleet(): array
    {
        return $this->all(self::SELECT . ' ORDER BY v.approval_status = \'pending\' DESC, v.license_plate');
    }

    public function find(int $vehicleId): ?array
    {
        return $this->one(self::SELECT . ' WHERE v.vehicle_id = ?', [$vehicleId]);
    }

    /** Records the decision. Only changes a vehicle that is still pending. */
    public function decide(int $vehicleId, string $status, int $staffId): int
    {
        return $this->run(
            "UPDATE vehicles SET approval_status = ?, approved_by = ?, approved_at = NOW()
              WHERE vehicle_id = ? AND approval_status = 'pending'",
            [$status, $staffId, $vehicleId]
        );
    }

    /** Marks the vehicle's open "documents updated" alerts as resolved. */
    public function resolveDocAlerts(int $vehicleId, int $staffId): void
    {
        $this->run(
            "UPDATE vehicle_alerts SET resolved_by = ?, resolved_at = NOW()
              WHERE vehicle_id = ? AND alert_type = 'doc_updated' AND resolved_at IS NULL",
            [$staffId, $vehicleId]
        );
    }
}
