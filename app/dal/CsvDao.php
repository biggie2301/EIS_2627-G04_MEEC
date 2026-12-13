<?php
/* =============================================================================
   CsvDao — the rows exported to CSV files (administrator back-office).
   Password hashes are never exported.
   ============================================================================= */
class CsvDao extends Dao
{
    public function users(?string $role = null): array
    {
        $sql = 'SELECT user_id, name, username, email, phone, nif, role, account_status, created_at FROM users';
        return $role ? $this->all($sql . ' WHERE role = ? ORDER BY user_id', [$role]) : $this->all($sql . ' ORDER BY user_id');
    }

    public function vehicles(): array
    {
        return $this->all(
            'SELECT v.vehicle_id, c.email AS courier_email, t.type_name AS type, v.license_plate, v.model,
                    v.insurance_expiry_date, v.inspection_expiry_date, v.approval_status, v.created_at
               FROM vehicles v JOIN users c ON c.user_id = v.courier_id JOIN vehicle_types t ON t.type_id = v.type_id
              ORDER BY v.vehicle_id'
        );
    }

    public function orders(): array
    {
        return $this->all(
            'SELECT o.order_id, c.email AS client_email, o.status, o.origin_lat, o.origin_long, o.dest_lat, o.dest_long,
                    o.distance_km, o.total_weight_kg, o.total_volume_m3, o.actual_weight_kg, o.price_eur, o.rto_fee_eur,
                    cu.email AS courier_email, o.created_at, o.completed_at
               FROM orders o JOIN users c ON c.user_id = o.client_id
               LEFT JOIN routes r ON r.route_id = o.route_id LEFT JOIN users cu ON cu.user_id = r.courier_id
              ORDER BY o.order_id'
        );
    }

    public function userByEmail(string $email): ?array
    {
        return $this->one('SELECT user_id, role, account_status FROM users WHERE email = ?', [$email]);
    }

    public function typeByName(string $name): ?array
    {
        return $this->one('SELECT * FROM vehicle_types WHERE LOWER(type_name) = LOWER(?)', [$name]);
    }

    public function createImportedVehicle(int $courierId, int $typeId, string $plate, string $model, string $ins, string $insp): int
    {
        return $this->insert(
            "INSERT INTO vehicles (courier_id, type_id, license_plate, model, insurance_expiry_date, inspection_expiry_date,
                                   approval_status, docs_updated_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW(), NOW())",
            [$courierId, $typeId, $plate, $model, $ins, $insp]
        );
    }
}
