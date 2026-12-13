<?php
/* =============================================================================
   VehicleTypeDao — the vehicle categories and their capacity limits.
   ============================================================================= */
class VehicleTypeDao extends Dao
{
    public function listAll(): array
    {
        return $this->all('SELECT * FROM vehicle_types ORDER BY type_id');
    }

    public function find(int $typeId): ?array
    {
        return $this->one('SELECT * FROM vehicle_types WHERE type_id = ?', [$typeId]);
    }
}
