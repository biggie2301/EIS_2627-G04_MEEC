<?php
/* =============================================================================
   PricingService — the pricing model of the Sprint 2 brief:
       Price = Fee_base + (Distance_km × Rate_km) + (Chargeable_kg × Rate_kg)
       Chargeable_kg = MAX(actual weight kg, volume m³ × volumetric factor 200)
   The volumetric weight makes light but bulky parcels pay for the space they
   take in the vehicle. The rates come from pricing_config (set by the admin).
   ============================================================================= */
class PricingService
{
    public function current(): array
    {
        return self::formatConfig((new PricingDao())->current());
    }

    /** Price breakdown for a distance, weight and volume with the given config row. */
    public static function price(array $config, float $distanceKm, float $weightKg, float $volumeM3): array
    {
        $factor     = (float) $config['volumetric_factor'];
        $volumetric = round($volumeM3 * $factor, 2);
        $chargeable = max($weightKg, $volumetric);
        $base       = (float) $config['fee_base'];
        $distance   = round($distanceKm * (float) $config['rate_km'], 2);
        $weight     = round($chargeable * (float) $config['rate_kg'], 2);
        return [
            'pricing_id'        => (int) $config['pricing_id'],
            'fee_base'          => $base,
            'rate_km'           => (float) $config['rate_km'],
            'rate_kg'           => (float) $config['rate_kg'],
            'volumetric_factor' => (int) $factor,
            'distance_km'       => round($distanceKm, 2),
            'weight_kg'         => round($weightKg, 2),
            'volumetric_kg'     => $volumetric,
            'chargeable_kg'     => round($chargeable, 2),
            'distance_part'     => $distance,
            'weight_part'       => $weight,
            'total'             => round($base + $distance + $weight, 2),
        ];
    }

    public static function formatConfig(array $c): array
    {
        return [
            'pricing_id'        => (int) $c['pricing_id'],
            'fee_base'          => (float) $c['fee_base'],
            'rate_km'           => (float) $c['rate_km'],
            'rate_kg'           => (float) $c['rate_kg'],
            'volumetric_factor' => (int) $c['volumetric_factor'],
            'created_at'        => $c['created_at'],
        ];
    }
}
