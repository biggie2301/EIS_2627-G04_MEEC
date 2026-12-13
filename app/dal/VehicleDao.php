<?php
/* =============================================================================
   VehicleDao — SQL for a courier's vehicles (and the alerts they raise).
   Every query joins vehicle_types, because the capacity limits are stored
   per type.
   ============================================================================= */
class VehicleDao extends Dao
{
    private const SELECT = 'SELECT v.*, t.type_name, t.max_weight_kg, t.max_volume_m3
                              FROM vehicles v
                              JOIN vehicle_types t ON t.type_id = v.type_id';

    public function byCourier(int $courierId): array
    {
        return $this->all(self::SELECT . ' WHERE v.courier_id = ? ORDER BY v.created_at DESC, v.vehicle_id DESC', [$courierId]);
    }

    public function find(int $vehicleId): ?array
    {
        return $this->one(self::SELECT . ' WHERE v.vehicle_id = ?', [$vehicleId]);
    }

    public function plateTaken(string $plate): bool
    {
        return (bool) $this->value('SELECT COUNT(*) FROM vehicles WHERE license_plate = ?', [$plate]);
    }

    public function create(array $v): int
    {
        return $this->insert(
            'INSERT INTO vehicles (courier_id, type_id, license_plate, model, insurance_expiry_date,
                                   inspection_expiry_date, insurance_doc, inspection_doc,
                                   approval_status, docs_updated_at)
             VALUES (:courier_id, :type_id, :plate, :model, :ins_date, :insp_date, :ins_doc, :insp_doc,
                     \'pending\', NOW())',
            [
                'courier_id' => $v['courier_id'],
                'type_id'    => $v['type_id'],
                'plate'      => $v['license_plate'],
                'model'      => $v['model'],
                'ins_date'   => $v['insurance_expiry_date'],
                'insp_date'  => $v['inspection_expiry_date'],
                'ins_doc'    => $v['insurance_doc'],
                'insp_doc'   => $v['inspection_doc'],
            ]
        );
    }

    /**
     * New document for "insurance" or "inspection". The vehicle goes back to
     * 'pending' until staff checks it again.
     */
    public function replaceDocument(int $vehicleId, string $kind, string $expiryDate, string $path): void
    {
        $dateColumn = $kind === 'insurance' ? 'insurance_expiry_date' : 'inspection_expiry_date';
        $docColumn  = $kind === 'insurance' ? 'insurance_doc' : 'inspection_doc';
        $this->run(
            "UPDATE vehicles
                SET $dateColumn = ?, $docColumn = ?, approval_status = 'pending',
                    approved_by = NULL, approved_at = NULL, docs_updated_at = NOW()
              WHERE vehicle_id = ?",
            [$expiryDate, $path, $vehicleId]
        );
    }

    public function addAlert(int $vehicleId, string $type, string $message): void
    {
        $this->insert(
            'INSERT INTO vehicle_alerts (vehicle_id, alert_type, message) VALUES (?, ?, ?)',
            [$vehicleId, $type, $message]
        );
    }
}
