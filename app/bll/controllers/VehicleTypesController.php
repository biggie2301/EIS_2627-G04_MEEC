<?php
/* =============================================================================
   VehicleTypesController — the vehicle categories and their capacity limits.
   GET /api/vehicle-types → [{type_id, type_name, description, max_weight_kg, max_volume_m3}]
   ============================================================================= */
class VehicleTypesController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'list'],
        ];
    }

    public function list(array $params): void
    {
        $this->user();          /* any logged-in user */
        $types = array_map(function (array $t): array {
            return [
                'type_id'       => (int) $t['type_id'],
                'type_name'     => $t['type_name'],
                'description'   => $t['description'],
                'max_weight_kg' => (float) $t['max_weight_kg'],
                'max_volume_m3' => (float) $t['max_volume_m3'],
            ];
        }, (new VehicleTypeDao())->listAll());
        $this->ok($types);
    }
}
