<?php
/* =============================================================================
   AlertDao — SQL for vehicle alerts shown to staff (UC-20).
   ============================================================================= */
class AlertDao extends Dao
{
    public function open(): array
    {
        return $this->all(
            "SELECT a.*, v.license_plate, v.model, v.insurance_expiry_date, v.inspection_expiry_date, v.approval_status,
                    t.type_name, c.name AS courier_name
               FROM vehicle_alerts a
               JOIN vehicles v ON v.vehicle_id = a.vehicle_id
               JOIN vehicle_types t ON t.type_id = v.type_id
               JOIN users c ON c.user_id = v.courier_id
              WHERE a.resolved_at IS NULL
              ORDER BY CASE a.alert_type WHEN 'insurance_expired' THEN 0 WHEN 'inspection_expired' THEN 0
                                         WHEN 'doc_updated' THEN 1 ELSE 2 END, a.created_at DESC"
        );
    }

    /** Vehicles that are approved or waiting, with their expiry dates (for the expiry check). */
    public function vehiclesToCheck(): array
    {
        return $this->all(
            "SELECT vehicle_id, license_plate, insurance_expiry_date, inspection_expiry_date, docs_updated_at
               FROM vehicles WHERE approval_status IN ('approved','pending')"
        );
    }

    /**
     * True when this vehicle already has an open alert of this type for the
     * same document ($kind = 'Insurance' or 'Inspection'; the two expired
     * types already name the document, 'expiring_soon' is told apart by the
     * start of the message).
     */
    public function hasOpen(int $vehicleId, string $type, string $kind): bool
    {
        return (bool) $this->value(
            "SELECT COUNT(*) FROM vehicle_alerts
              WHERE vehicle_id = ? AND alert_type = ? AND resolved_at IS NULL
                AND (alert_type <> 'expiring_soon' OR message LIKE ?)",
            [$vehicleId, $type, '%' . $kind . '%']
        );
    }

    /**
     * True when this alert was already raised (open or resolved) for the
     * current documents, i.e. after the courier last uploaded them: once
     * staff mark it resolved it is not raised again until a new document.
     */
    public function raisedSince(int $vehicleId, string $type, string $kind, ?string $docsUpdatedAt): bool
    {
        return (bool) $this->value(
            "SELECT COUNT(*) FROM vehicle_alerts
              WHERE vehicle_id = ? AND alert_type = ?
                AND (alert_type <> 'expiring_soon' OR message LIKE ?)
                AND created_at >= ?",
            [$vehicleId, $type, '%' . $kind . '%', $docsUpdatedAt ?? '1970-01-01 00:00:00']
        );
    }

    public function create(int $vehicleId, string $type, string $message): void
    {
        $this->insert('INSERT INTO vehicle_alerts (vehicle_id, alert_type, message, created_at) VALUES (?, ?, ?, NOW())',
            [$vehicleId, $type, $message]);
    }

    public function resolve(int $alertId, int $staffId): bool
    {
        return $this->run('UPDATE vehicle_alerts SET resolved_by = ?, resolved_at = NOW() WHERE alert_id = ? AND resolved_at IS NULL',
            [$staffId, $alertId]) === 1;
    }

    public function counts(string $today, string $in30): array
    {
        return $this->one(
            "SELECT
               (SELECT COUNT(*) FROM users WHERE role = 'courier' AND account_status = 'pending') AS couriers_pending,
               (SELECT COUNT(*) FROM vehicles WHERE approval_status = 'pending') AS vehicles_pending,
               (SELECT COUNT(*) FROM vehicles WHERE approval_status <> 'rejected'
                   AND (insurance_expiry_date < ? OR inspection_expiry_date < ?)) AS expired,
               (SELECT COUNT(*) FROM vehicles WHERE approval_status <> 'rejected'
                   AND ((insurance_expiry_date >= ? AND insurance_expiry_date <= ?)
                     OR (inspection_expiry_date >= ? AND inspection_expiry_date <= ?))) AS expiring",
            [$today, $today, $today, $in30, $today, $in30]
        );
    }
}
