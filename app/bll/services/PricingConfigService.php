<?php
/* =============================================================================
   PricingConfigService — the administrator sets the price parameters
   (fee_base, rate_km, rate_kg, volumetric factor). A change creates a new
   version: new orders use it, old orders keep the price they were charged.
   ============================================================================= */
class PricingConfigService
{
    public function overview(array $user): array
    {
        $current = (new PricingDao())->current();
        $data = [
            'current' => PricingService::formatConfig($current),
            /* example shown on the admin page: 10 km, 5 kg, 0.01 m³ */
            'example' => PricingService::price($current, 10, 5, 0.01),
        ];
        if ($user['role'] === 'admin') {
            $data['history'] = array_map(function ($p) {
                return PricingService::formatConfig($p) + ['set_by_name' => $p['set_by_name']];
            }, (new PricingConfigDao())->history());
        }
        return $data;
    }

    public function update(array $admin, array $input): array
    {
        $v = new Validator($input);
        $fee    = $v->number('fee_base', 'Base fee', 0, 1000);
        $km     = $v->number('rate_km', 'Rate per km', 0, 100);
        $kg     = $v->number('rate_kg', 'Rate per kg', 0, 100);
        $factor = $v->integer('volumetric_factor', 'Volumetric factor', 1, 1000);
        $v->check();
        (new PricingConfigDao())->create(round($fee, 2), round($km, 2), round($kg, 2), $factor, $admin['user_id']);
        return $this->overview($admin);
    }
}
