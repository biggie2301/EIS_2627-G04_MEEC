<?php
/* =============================================================================
   PricingConfigDao — history of the price parameters and new versions.
   A change never edits an old row: it inserts a new one, so every order keeps
   the prices it was charged with (orders.pricing_id).
   ============================================================================= */
class PricingConfigDao extends Dao
{
    public function history(): array
    {
        return $this->all(
            'SELECT p.*, u.name AS set_by_name FROM pricing_config p LEFT JOIN users u ON u.user_id = p.set_by
              ORDER BY p.pricing_id DESC LIMIT 20'
        );
    }

    public function create(float $feeBase, float $rateKm, float $rateKg, int $factor, int $adminId): int
    {
        return $this->insert(
            'INSERT INTO pricing_config (fee_base, rate_km, rate_kg, volumetric_factor, set_by, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())',
            [$feeBase, $rateKm, $rateKg, $factor, $adminId]
        );
    }
}
